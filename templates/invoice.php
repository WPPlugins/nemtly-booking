<?php
/**
 * DESCRIPTION: Invoice HTML that Invoice_Service turns into a PDF with dompdf.
 * DESCRIPTION: Plain tables and inline CSS only (dompdf: CSS 2.1); colors copy the neutral tokens in tailwind.config.js.
 *
 * Variables: $invoice (array from Invoice_Service::data_for() or sample_data()), $money (callable: amount → string).
 *
 * @package NemtlyBooking
 */

defined( 'ABSPATH' ) || exit;

$business   = $invoice['business'];
$customer   = $invoice['customer'];
$pricing    = $invoice['pricing'];
$summary    = $invoice['summary'];
$tax_name   = '' !== ( $pricing['tax_label'] ?? '' ) ? $pricing['tax_label'] : __( 'Tax', 'nemtly-booking' );
$tax_amount = (float) ( $pricing['tax'] ?? 0 );
$included   = ! empty( $pricing['prices_include_tax'] );
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #0F0F10; }
	table { width: 100%; border-collapse: collapse; }
	td, th { vertical-align: top; padding: 4pt 0; }
	.muted { color: #5B5B62; }
	.right, .lines th.right { text-align: right; }
	.title { font-size: 20pt; font-weight: bold; }
	.lines th { border-bottom: 1px solid #D6D4CD; text-align: left; font-weight: bold; }
	.lines td { border-bottom: 1px solid #E7E5DF; }
	.totals td { padding: 2pt 0; }
	.strong { font-weight: bold; }
	.footer { margin-top: 24pt; color: #5B5B62; }
	.logo { max-height: 48pt; max-width: 160pt; }
</style>
</head>
<body>
	<table>
		<tr>
			<td>
				<?php if ( '' !== $business['logo'] ) : ?>
					<img class="logo" src="<?php echo esc_attr( $business['logo'] ); ?>" alt="">
					<br>
				<?php endif; ?>
				<span class="strong"><?php echo esc_html( $business['name'] ); ?></span><br>
				<?php echo nl2br( esc_html( $business['address'] ) ); ?>
				<?php if ( '' !== $business['tax_number'] ) : ?>
					<br><?php echo esc_html( $tax_name . ': ' . $business['tax_number'] ); ?>
				<?php endif; ?>
			</td>
			<td class="right">
				<div class="title"><?php esc_html_e( 'Invoice', 'nemtly-booking' ); ?></div>
				<?php echo esc_html( $invoice['number'] ); ?><br>
				<span class="muted"><?php echo esc_html( $invoice['date'] ); ?></span>
			</td>
		</tr>
	</table>

	<p>
		<span class="muted"><?php esc_html_e( 'Billed to', 'nemtly-booking' ); ?></span><br>
		<span class="strong"><?php echo esc_html( $customer['name'] ); ?></span><br>
		<?php echo esc_html( $customer['email'] ); ?>
		<?php if ( '' !== $customer['address'] ) : ?>
			<br><?php echo nl2br( esc_html( $customer['address'] ) ); ?>
		<?php endif; ?>
	</p>

	<table class="lines">
		<tr>
			<th><?php esc_html_e( 'Description', 'nemtly-booking' ); ?></th>
			<th class="right"><?php esc_html_e( 'Amount', 'nemtly-booking' ); ?></th>
		</tr>
		<tr>
			<td>
				<?php echo esc_html( $invoice['item']['title'] ); ?><br>
				<span class="muted"><?php echo esc_html( $invoice['item']['when'] ); ?></span>
			</td>
			<td class="right"><?php echo esc_html( $money( $pricing['subtotal'] ?? 0 ) ); ?></td>
		</tr>
	</table>

	<table class="totals">
		<?php if ( (float) ( $pricing['discount'] ?? 0 ) > 0 ) : ?>
			<tr>
				<td>
					<?php
					/* translators: %s: coupon code */
					echo esc_html( sprintf( __( 'Coupon %s', 'nemtly-booking' ), $pricing['coupon_code'] ?? '' ) );
					?>
				</td>
				<td class="right">-<?php echo esc_html( $money( $pricing['discount'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $tax_amount > 0 && ! $included ) : ?>
			<tr>
				<td><?php echo esc_html( sprintf( '%s (%s%%)', $tax_name, $pricing['tax_rate'] ?? 0 ) ); ?></td>
				<td class="right"><?php echo esc_html( $money( $tax_amount ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr class="strong">
			<td><?php esc_html_e( 'Total', 'nemtly-booking' ); ?></td>
			<td class="right"><?php echo esc_html( $money( $pricing['total'] ?? 0 ) ); ?></td>
		</tr>
		<?php if ( $tax_amount > 0 && $included ) : ?>
			<tr class="muted">
				<td colspan="2">
					<?php
					/* translators: 1: tax name, e.g. GST, 2: rate, 3: tax amount with currency symbol */
					echo esc_html( sprintf( __( 'Includes %1$s (%2$s%%) of %3$s', 'nemtly-booking' ), $tax_name, $pricing['tax_rate'] ?? 0, $money( $tax_amount ) ) );
					?>
				</td>
			</tr>
		<?php endif; ?>

		<?php foreach ( $summary['payments'] as $payment_row ) : ?>
			<tr>
				<td>
					<?php echo esc_html( $payment_row['label'] ); ?>
					<span class="muted"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $payment_row['date'] ) ); ?></span>
				</td>
				<td class="right">-<?php echo esc_html( $money( $payment_row['amount'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( $summary['refunded'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Refunded', 'nemtly-booking' ); ?></td>
				<td class="right"><?php echo esc_html( $money( $summary['refunded'] ) ); ?></td>
			</tr>
		<?php endif; ?>

		<tr class="strong">
			<td><?php esc_html_e( 'Amount due', 'nemtly-booking' ); ?></td>
			<td class="right">
				<?php
				echo esc_html(
					$summary['due'] > 0 || $summary['paid'] <= 0 ? $money( $summary['due'] ) : __( 'Paid in full', 'nemtly-booking' )
				);
				?>
			</td>
		</tr>
	</table>

	<?php if ( '' !== $invoice['footer'] ) : ?>
		<div class="footer"><?php echo nl2br( esc_html( $invoice['footer'] ) ); ?></div>
	<?php endif; ?>
</body>
</html>
