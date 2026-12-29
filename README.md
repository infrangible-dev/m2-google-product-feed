# Infrangible Google Product Feed

Writes the products of the shop as product feed for the Google Merchant Center (Google Shopping, free listings), with
variants, prices, availability and images. The feed is an integration of
[Infrangible Catalog Product Feed](https://www.infrangible.dev/modules/catalog-product-feed), whose full export writes
it on a schedule and whose delta export keeps the price and the stock of the changed products current.

## The feed

Each enabled store view gets its feed as XML (RSS 2.0) at `pub/media/google_product_feed/<store code>.xml`, for example
`https://shop.example/media/google_product_feed/default.xml`. Stores > Configuration > Infrangible Solutions > Google
Product Feed shows the addresses. Enter the address in the Google Merchant Center as file with a scheduled fetch.

- **One item per product that can be bought.** Configurable products have no item of their own: each variant is an item
  with the SKU of the configurable product as `item_group_id`. The `link` of a variant selects its options on the
  product page.
- **Variants** take the values of their configurable product that they have no value for (description, brand, image,
  category), but never its ID, price, sale price, availability, GTIN, MPN, weight or additional images, which show other
  variants.
- **Prices as Google wants them:** with the tax that guests of the store view pay, for the USA and Canada without tax, no
  matter how the shop enters and shows its prices, in the currency that the store view shows.
- **Identifiers:** a GTIN with a wrong check digit or for internal use is left out, since Google rejects the product
  otherwise. Products without GTIN and without brand and MPN get `identifier_exists` = `no`.
- **Products without a required value are left out** and logged with the missing fields, also products with a price of 0.
  Too long texts are cut at a word.
- **Images:** Google rejects images below 500 x 500 pixels from January 31, 2027. The full export logs the products whose
  image is smaller; they stay in the feed.
- The full export replaces the feed when it is complete, so Google never fetches a part of it.

## Fields

The feed attributes of Infrangible > Google Product Feed > Feed Attributes fill these fields; the installation adds
them from the product attributes that the shop has, and they can be changed, removed or completed:

| Field                   | Source                                                                                |
|-------------------------|---------------------------------------------------------------------------------------|
| `id`                    | SKU; SKUs with more than 50 characters are shortened with a checksum                  |
| `title`                 | name                                                                                  |
| `description`           | description without HTML; the title if it has none                                    |
| `link`                  | URL of the product                                                                    |
| `image_link`            | base image                                                                            |
| `additional_image_link` | up to 10 other images of the gallery, without hidden images                           |
| `availability`          | `in_stock` or `out_of_stock` from the stock status                                    |
| `price`                 | price; the lowest price for bundle and grouped products                               |
| `sale_price`            | final price with special prices and catalog price rules, if it is below the price     |
| `brand`                 | manufacturer; without manufacturer the default brand of the settings                  |
| `condition`             | `new`                                                                                 |
| `product_type`          | the longest category path of the product, for example `Men > Tops > Hoodies`          |
| `color`, `size`, `material`, `pattern`, `gender` | the product attributes with these codes; for variants also the options they differ in |
| `shipping_weight`       | weight with the weight unit of the store                                              |

**Add the GTIN:** Magento has no product attribute for it, so add feed attributes with the codes `gtin` and `mpn` for
the attributes of your shop. Products with a GTIN are shown more often.

Any other field of the
[product data specification](https://support.google.com/merchants/answer/7052112) can be added the same way, for example
`google_product_category`, `age_group`, `unit_pricing_measure` or `custom_label_0`; fields with parts like `shipping` are
set up in the Merchant Center. Codes may only contain lowercase letters, numbers and
underscores. English and German names of genders (Men, Damen) are translated, several genders become
`unisex`.

The custom fields `google_price` and `google_sale_price` are available for feed attributes. Feed attributes with
"Delta-Index" are updated by the delta export; the others keep their value until the next full export.

## Configuration

Stores > Configuration > Infrangible Solutions > Google Product Feed > Google Merchant Center:

| Setting                      | Default         | Scope      | Effect                                                       |
|------------------------------|-----------------|------------|--------------------------------------------------------------|
| Enable                       | No              | store view | writes the feed of the store view                            |
| Feed Address                 |                 | store view | the address of the feed, to enter in the Merchant Center     |
| Schedule of the Full Export  | `0 */6 * * *`   | global     | cron expression of the full export (every six hours)         |
| Update changed Products      | Yes             | store view | the delta export updates the changed products every minute   |
| Target Country               | default country | store view | the USA and Canada get prices without tax                    |
| Default Brand                |                 | store view | brand of products without manufacturer, for own brands only  |

The tax rate is the one of Stores > Configuration > Sales > Tax > Default Tax Destination Calculation for guests, like on
the product page. To offer products in several countries or currencies, use a store view for each.

The cron job `task_catalog_product_feed_full` of Catalog Product Feed checks the schedule every 15 minutes; the cron
job `task_catalog_product_feed_delta` runs the delta export every minute. The first feed of a store view needs a full
export; the delta export skips store views without feed. Run it on the console without waiting for the schedule:

```bash
bin/magento task:catalog_product_feed_full --force --integration=google --store_code=default
```

## Requirements

- Magento Open Source or Adobe Commerce 2.4.6 or newer
- PHP 8.1 or newer
- [Infrangible Catalog Product Feed](https://www.infrangible.dev/modules/catalog-product-feed) 2.2 or newer

## Installation

```bash
composer require infrangible/m2-google-product-feed
bin/magento module:enable Infrangible_GoogleProductFeed
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

## License

Infrangible Google Product Feed is licensed under the MIT License - see the LICENSE file for details.
