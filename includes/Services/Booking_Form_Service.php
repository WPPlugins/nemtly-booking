<?php
/**
 * DESCRIPTION: Booking form questions — sanitizes admin-defined fields (site-wide and per event),
 * validates customers' answers server-side, and formats stored answers for emails.
 *
 * @package NemtlyBooking\Services
 */

namespace NemtlyBooking\Services;

/**
 * Booking Form Service class
 *
 * @since PBOOKING_SINCE
 */
class Booking_Form_Service {

    /**
     * Post meta key holding an event's own question list (JSON). Present only
     * when the event overrides the site-wide questions.
     *
     * @since PBOOKING_SINCE
     */
    const META_FIELDS = 'nemtly_booking_fields';

    /**
     * Field types the builder offers.
     *
     * @since PBOOKING_SINCE
     */
    const FIELD_TYPES = [ 'text', 'textarea', 'email', 'tel', 'number', 'date', 'select', 'radio', 'checkbox', 'heading' ];

    /**
     * Keys used by the built-in form fields; custom questions may not reuse them.
     *
     * @since PBOOKING_SINCE
     */
    const RESERVED_KEYS = [ 'firstname', 'lastname', 'email', 'phone', 'notes', 'reminder', 'terms' ];

    /**
     * Operators a conditional rule may use.
     *
     * @since PBOOKING_SINCE
     */
    const CONDITION_OPERATORS = [ 'is', 'is_not', 'contains', 'is_empty', 'is_not_empty' ];

    /**
     * Built-in fields an admin may adjust, and whether each can be relabelled.
     *
     * @since PBOOKING_SINCE
     */
    const BUILTIN_FIELDS = [
        'phone' => true,
        'notes' => true,
        'terms' => false,
    ];

    /**
     * Get the questions that apply to an event: its own list when it
     * overrides the site-wide one, otherwise the site-wide list.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $event_id Event post ID.
     *
     * @return array Sanitized field definitions.
     */
    public function get_event_fields( int $event_id ): array {
        $override = $this->get_event_override( $event_id );
        if ( null !== $override ) {
            return $override;
        }

        $settings = new Settings_Service();

        return $this->sanitize_fields( (array) $settings->get_setting( 'booking_form_fields', [] ) );
    }

    /**
     * Get an event's own question list.
     *
     * @since PBOOKING_SINCE
     *
     * @param int $event_id Event post ID.
     *
     * @return array|null Field definitions, or null when the event uses the site-wide list.
     */
    public function get_event_override( int $event_id ): ?array {
        $json = get_post_meta( $event_id, self::META_FIELDS, true );
        if ( ! is_string( $json ) || '' === $json ) {
            return null;
        }

        $fields = json_decode( $json, true );

        return is_array( $fields ) ? $this->sanitize_fields( $fields ) : null;
    }

    /**
     * Save or clear an event's own question list.
     *
     * @since PBOOKING_SINCE
     *
     * @param int        $event_id Event post ID.
     * @param array|null $fields   Field definitions, or null to fall back to the site-wide list.
     *
     * @return void
     */
    public function save_event_override( int $event_id, ?array $fields ): void {
        if ( null === $fields ) {
            delete_post_meta( $event_id, self::META_FIELDS );
            return;
        }

        update_post_meta( $event_id, self::META_FIELDS, wp_json_encode( $this->sanitize_fields( $fields ) ) );
    }

    /**
     * Normalize a list of field definitions. Unknown types are dropped, keys
     * are made unique and kept clear of the built-in field keys.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $fields Raw field definitions.
     *
     * @return array Sanitized field definitions.
     */
    public function sanitize_fields( array $fields ): array {
        $clean = [];
        $seen  = [];

        foreach ( array_values( $fields ) as $index => $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            $type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : '';
            if ( ! in_array( $type, self::FIELD_TYPES, true ) ) {
                continue;
            }

            $label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
            if ( '' === $label ) {
                continue;
            }

            $key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
            if ( '' === $key || in_array( $key, self::RESERVED_KEYS, true ) ) {
                $key = 'field_' . ( $index + 1 );
            }
            $base   = $key;
            $suffix = 2;
            while ( isset( $seen[ $key ] ) ) {
                $key = $base . '_' . $suffix;
                ++$suffix;
            }
            $seen[ $key ] = true;

            $options = [];
            if ( in_array( $type, [ 'select', 'radio' ], true ) && ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                foreach ( $field['options'] as $option ) {
                    $option = is_scalar( $option ) ? sanitize_text_field( (string) $option ) : '';
                    if ( '' !== $option && ! in_array( $option, $options, true ) ) {
                        $options[] = $option;
                    }
                }
            }

            // A choice question with nothing to choose from can't be answered.
            if ( in_array( $type, [ 'select', 'radio' ], true ) && empty( $options ) ) {
                continue;
            }

            $row = [
                'key'         => $key,
                'type'        => $type,
                'label'       => $label,
                'required'    => 'heading' !== $type && ! empty( $field['required'] ),
                'placeholder' => isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '',
                'options'     => $options,
            ];

            $conditions = $this->sanitize_conditions( $field['conditions'] ?? null, $clean );
            if ( null !== $conditions ) {
                $row['conditions'] = $conditions;
            }

            $clean[] = $row;
        }

        return $clean;
    }

    /**
     * Whether conditional logic (a Pro feature) is available.
     *
     * @since PBOOKING_SINCE
     *
     * @return bool
     */
    public function conditional_logic_enabled(): bool {
        /**
         * Filters whether booking form questions may carry conditional logic.
         *
         * @since PBOOKING_SINCE
         *
         * @param bool $enabled Whether conditional logic is available. Default true.
         */
        return (bool) apply_filters( 'nemtly_booking_conditional_logic_enabled', true );
    }

    /**
     * Normalize a field's conditions. Rules may only reference answerable
     * fields that come earlier in the form; anything else is dropped.
     *
     * @since PBOOKING_SINCE
     *
     * @param mixed $raw     Raw `conditions` value.
     * @param array $earlier Already-sanitized fields that precede this one.
     *
     * @return array|null `[ match, rules ]`, or null when no valid rule remains.
     */
    private function sanitize_conditions( $raw, array $earlier ): ?array {
        if ( ! is_array( $raw ) || empty( $raw['rules'] ) || ! is_array( $raw['rules'] ) || ! $this->conditional_logic_enabled() ) {
            return null;
        }

        $allowed = [];
        foreach ( $earlier as $field ) {
            if ( 'heading' !== $field['type'] ) {
                $allowed[] = $field['key'];
            }
        }

        $rules = [];
        foreach ( $raw['rules'] as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }

            $target   = isset( $rule['field'] ) ? sanitize_key( $rule['field'] ) : '';
            $operator = isset( $rule['operator'] ) ? sanitize_key( $rule['operator'] ) : '';
            if ( ! in_array( $target, $allowed, true ) || ! in_array( $operator, self::CONDITION_OPERATORS, true ) ) {
                continue;
            }

            $value   = isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '';
            $rules[] = [
                'field'    => $target,
                'operator' => $operator,
                'value'    => $value,
            ];
        }

        if ( empty( $rules ) ) {
            return null;
        }

        return [
            'match' => isset( $raw['match'] ) && 'any' === $raw['match'] ? 'any' : 'all',
            'rules' => $rules,
        ];
    }

    /**
     * Decide whether a question is shown, given the answers to earlier ones.
     * Same rule format and semantics as `isFieldVisible()` in the booking form JS.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $field  Field definition.
     * @param array $values Normalized answers keyed by field key; hidden fields are absent.
     *
     * @return bool
     */
    public function is_field_visible( array $field, array $values ): bool {
        if ( empty( $field['conditions']['rules'] ) ) {
            return true;
        }

        $any = 'any' === ( $field['conditions']['match'] ?? 'all' );

        foreach ( $field['conditions']['rules'] as $rule ) {
            $actual = isset( $values[ $rule['field'] ] ) ? (string) $values[ $rule['field'] ] : '';
            $wanted = (string) $rule['value'];

            switch ( $rule['operator'] ) {
                case 'is':
                    $passed = $actual === $wanted;
                    break;
                case 'is_not':
                    $passed = $actual !== $wanted;
                    break;
                case 'contains':
                    $passed = '' !== $wanted && false !== stripos( $actual, $wanted );
                    break;
                case 'is_empty':
                    $passed = '' === $actual;
                    break;
                case 'is_not_empty':
                    $passed = '' !== $actual;
                    break;
                default:
                    $passed = false;
            }

            if ( $any && $passed ) {
                return true;
            }
            if ( ! $any && ! $passed ) {
                return false;
            }
        }

        return ! $any;
    }

    /**
     * Normalize the built-in field settings (hide / relabel phone, notes, terms).
     *
     * @since PBOOKING_SINCE
     *
     * @param array $builtin Raw settings keyed by field.
     *
     * @return array Settings for every adjustable built-in field.
     */
    public function sanitize_builtin( array $builtin ): array {
        $clean = [];

        foreach ( self::BUILTIN_FIELDS as $field => $can_relabel ) {
            $row = isset( $builtin[ $field ] ) && is_array( $builtin[ $field ] ) ? $builtin[ $field ] : [];

            $clean[ $field ] = [
                'hidden' => ! empty( $row['hidden'] ),
                'label'  => $can_relabel && isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '',
            ];
        }

        return $clean;
    }

    /**
     * Validate a customer's answers against the event's questions and turn
     * them into the stored shape, keeping the question text as it read at
     * booking time.
     *
     * Answers for keys that aren't configured questions (fields injected by a
     * developer through the `nemtly_booking.booking.attendee_fields` JS filter)
     * are kept as-is, labelled with their key.
     *
     * @since PBOOKING_SINCE
     *
     * @param array $fields           Field definitions from get_event_fields().
     * @param mixed $raw              Answers keyed by field key, as sent by the booking form.
     * @param bool  $enforce_required Whether unanswered required questions are an error.
     *
     * @return array|\WP_Error List of [ key, label, type, value ] rows, or an error naming the first bad answer.
     */
    public function resolve_answers( array $fields, $raw, bool $enforce_required ) {
        $raw     = is_array( $raw ) ? $raw : [];
        $answers = [];
        $values  = [];

        foreach ( $fields as $field ) {
            $key = $field['key'];

            // Hidden questions are neither validated nor stored, and read as unanswered to later rules.
            if ( ! $this->is_field_visible( $field, $values ) ) {
                unset( $raw[ $key ] );
                continue;
            }

            if ( 'heading' === $field['type'] ) {
                continue;
            }

            $value = $raw[ $key ] ?? '';
            unset( $raw[ $key ] );

            if ( 'checkbox' === $field['type'] ) {
                $value = true === $value || in_array( $value, [ 1, '1', 'true', 'on', 'yes' ], true );
            } else {
                $value = is_scalar( $value ) ? trim( (string) $value ) : '';
                $value = 'textarea' === $field['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
            }

            $values[ $key ] = true === $value ? '1' : (string) ( false === $value ? '' : $value );

            if ( false === $value || '' === $value ) {
                if ( $field['required'] && $enforce_required ) {
                    return new \WP_Error(
                        'booking_field_required',
                        /* translators: %s: booking form question */
                        sprintf( __( 'Please answer: %s', 'nemtly-booking' ), $field['label'] ),
                        [ 'status' => 400 ]
                    );
                }
                continue;
            }

            if ( ! $this->is_valid_answer( $field, $value ) ) {
                return new \WP_Error(
                    'booking_field_invalid',
                    /* translators: %s: booking form question */
                    sprintf( __( 'Please check your answer to: %s', 'nemtly-booking' ), $field['label'] ),
                    [ 'status' => 400 ]
                );
            }

            $answers[] = [
                'key'   => $key,
                'label' => $field['label'],
                'type'  => $field['type'],
                'value' => $value,
            ];
        }

        foreach ( $raw as $key => $value ) {
            $key = sanitize_key( $key );
            if ( '' === $key || ! is_scalar( $value ) || '' === (string) $value ) {
                continue;
            }

            $answers[] = [
                'key'   => $key,
                'label' => $key,
                'type'  => 'text',
                'value' => sanitize_text_field( (string) $value ),
            ];
        }

        return $answers;
    }

    /**
     * Check a non-empty answer matches its question's type.
     *
     * @since PBOOKING_SINCE
     *
     * @param array       $field Field definition.
     * @param string|bool $value Normalized answer.
     *
     * @return bool
     */
    private function is_valid_answer( array $field, $value ): bool {
        switch ( $field['type'] ) {
            case 'email':
                return (bool) is_email( $value );
            case 'number':
                return is_numeric( $value );
            case 'tel':
                return (bool) preg_match( '/^\+?[\d\s\-().]{3,30}$/', $value );
            case 'date':
                $date = \DateTime::createFromFormat( 'Y-m-d', $value );
                return $date && $date->format( 'Y-m-d' ) === $value;
            case 'select':
            case 'radio':
                return in_array( $value, $field['options'], true );
            default:
                return true;
        }
    }

    /**
     * Render stored answers as plain-text lines ("Label: answer") for emails.
     *
     * @since PBOOKING_SINCE
     *
     * @param mixed $answers Stored `booking_meta.custom_fields` rows.
     *
     * @return string One line per answer; empty when there are none.
     */
    public function format_answers( $answers ): string {
        if ( ! is_array( $answers ) ) {
            return '';
        }

        $lines = [];
        foreach ( $answers as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) ) {
                continue;
            }

            $value   = true === $row['value'] ? __( 'Yes', 'nemtly-booking' ) : (string) $row['value'];
            $lines[] = $row['label'] . ': ' . $value;
        }

        return implode( "\n", $lines );
    }
}
