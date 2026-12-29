# Changelog

## 1.0.0

### Added

- Product feed for the Google Merchant Center per store view as XML in `pub/media/google_product_feed`, written by the
  full export of Infrangible Catalog Product Feed on a schedule and updated by its delta export.
- One item per product that can be bought; variants of configurable products with `item_group_id`, their options as
  `color`, `size`, `material`, `pattern` and `gender`, and the other values of their configurable product.
- Prices with tax, for the USA and Canada without tax, in the currency of the store view; sale prices from special
  prices and catalog price rules.
- Checks of the required fields, GTINs, sale prices, allowed values and lengths; `identifier_exists` for products without
  identifiers; a log entry for images below 500 x 500 pixels.
- Feed attributes for the fields of Google, editable in Infrangible > Google Product Feed > Feed Attributes, and the
  custom fields `google_price` and `google_sale_price`.
- Translations into 24 locales, unit tests, README.
