# Nemtly Booking - Translation Files

This is the plugin's `Domain Path`. Translations come from [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/nemtly-booking/), so no `.po`/`.mo` files are committed here.

## Local POT

To generate a template for local testing (needs WP-CLI):

```bash
wp i18n make-pot . languages/nemtly-booking.pot
```

## Adding a local translation

1. Copy `nemtly-booking.pot` to `nemtly-booking-{locale}.po`
2. Translate the strings with Poedit or similar
3. Compile it: `wp i18n make-mo languages/nemtly-booking-{locale}.po languages/`
