# BenWake_PerfWatchMeta

A Magento 2 module that adds two meta tags to the `<head>` of every frontend page, for PerfWatch RUM:

```html
<meta name="page-type" content="product">
<meta name="page-cacheable" content="true">
```

PerfWatch's `rum.js` already reads `page-type` and sends it as `pt` in the beacon. Nothing reads `page-cacheable` yet (see [Follow-up in PerfWatch](#follow-up-in-perfwatch)).

Requires Magento 2.4.4+ (PHP 8.1+). Works with Luma, Blank and Hyvä, since all of them render the `head.additional` block.

## Install

With Composer, from the Magento root (the repository is private, so Composer needs GitHub access to it):

```bash
composer config repositories.perfwatch-meta vcs git@github.com:benwake1/magento2-perfwatch-meta.git
composer require benwake/module-perfwatch-meta:dev-main
```

Or copy this repository into `app/code/BenWake/PerfWatchMeta`:

```bash
git clone git@github.com:benwake1/magento2-perfwatch-meta.git app/code/BenWake/PerfWatchMeta
rm -rf app/code/BenWake/PerfWatchMeta/.git
```

Then enable it:

```bash
bin/magento module:enable BenWake_PerfWatchMeta
bin/magento setup:upgrade
bin/magento cache:flush
```

In production mode, also run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy` as you normally would after `setup:upgrade`.

To check it, view the source of any page and look in `<head>`:

```bash
curl -s https://your-store.test/ | grep -E 'name="page-(type|cacheable)"'
```

## Configuration

**Stores > Configuration > PerfWatch > Meta Tags** (default, website and store view scope):

| Setting | Default | What it does |
|---|---|---|
| Page Type Tag > Enabled | Yes | Outputs `<meta name="page-type">` |
| Page Cacheable Tag > Enabled | Yes | Outputs `<meta name="page-cacheable">` |
| Page Cacheable Tag > List Non-cacheable Blocks | Developer mode only | When the page isn't cacheable, adds `data-blocks="block.a,block.b"` naming the offending blocks |

Flush the full-page cache after changing these settings, because cached pages keep the tags they were rendered with.

## How the page type is worked out

The module takes the request's full action name (`route_controller_action`, which is also the page's most specific layout handle) and maps it:

1. **Exact match** from the `exactMap` list.
2. Otherwise the **longest matching prefix** from the `prefixMap` list.
3. Otherwise the **full action name itself**, e.g. `contact_index_index`.

The result is lowercased and anything other than `a-z 0-9 _ -` becomes `_`.

| Full action name | `page-type` |
|---|---|
| `cms_index_index` | `home` |
| `cms_page_view` | `cms` |
| `cms_noroute_index` | `404` |
| `catalog_category_view` | `category` |
| `catalog_product_view` | `product` |
| `catalogsearch_result_index`, `catalogsearch_advanced_result` | `search` |
| `checkout_cart_index` | `cart` |
| `checkout_index_index` | `checkout` |
| `checkout_onepage_success`, `multishipping_checkout_success` | `success` |
| `customer_*`, `sales_order_*`, `wishlist_*`, `review_customer_*`, `newsletter_manage_*`, `vault_cards_*`, `downloadable_customer_*` | `account` |
| anything else | the full action name |

A product or category that doesn't exist is forwarded to `cms_noroute_index`, so it reports as `404`.

### Extending the mapping

Both lists are `di.xml` array arguments on `BenWake\PerfWatchMeta\Model\PageTypeResolver`. Magento merges array arguments across modules, so another module can add or override entries in its own `etc/di.xml` (add `BenWake_PerfWatchMeta` to that module's `<sequence>` so its entries win):

```xml
<type name="BenWake\PerfWatchMeta\Model\PageTypeResolver">
    <arguments>
        <argument name="exactMap" xsi:type="array">
            <item name="contact_index_index" xsi:type="string">contact</item>
            <item name="blog_post_view" xsi:type="string">blog</item>
        </argument>
        <argument name="prefixMap" xsi:type="array">
            <item name="amasty_storelocator_" xsi:type="string">stores</item>
        </argument>
    </arguments>
</type>
```

## How the cacheable flag is worked out

Magento skips the full-page cache for a whole page if any `<block>` in its merged layout XML has `cacheable="false"`. The module asks the page's own layout object, using `Magento\Framework\View\Layout::isCacheable()`. That is the same check `Magento_PageCache` uses to decide whether to cache the page. It looks for `//block[@cacheable="false"]` in the merged layout XML and counts only blocks that were actually generated, so a block removed with `<referenceBlock remove="true"/>` doesn't count. `<referenceBlock cacheable="false"/>` doesn't count either, which matches Magento.

- `true`: the page can go into the FPC (Varnish or built-in).
- `false`: the page is rendered on every request.

When **List Non-cacheable Blocks** applies, the same XPath is run on the merged layout and the matching block names that are in the page structure go into `data-blocks`. The default is **Developer mode only**, so block names are never exposed in production unless you choose **Yes (all modes)**.

Pages served from the FPC will always show `true`, because only cacheable pages get stored. Pages that show `false` are the interesting ones: each of those requests misses the cache.

## Full-page cache safety

- The tags come from a plain template block (`perfwatch.meta`) inside `head.additional`, added on the `default` handle. They're rendered into the HTML that gets cached, so cached hits carry the tags without extra work.
- The block has no `cacheable="false"`, no `ttl` (so no ESI) and isn't private content. The module never makes a page uncacheable.
- It only uses page-level inputs: the action name, the layout and store config. It doesn't read the session, customer or quote, so a cached copy is correct for every visitor.

## Follow-up in PerfWatch

PerfWatch (the separate `benwake1/perfwatch` repository) doesn't capture `page-cacheable` yet. That needs a small change there:

1. **`rum/src/index.js`**: read `<meta name="page-cacheable">` the same way as `page-type`, and send it in the beacon (for example as `pc: "1" | "0"`). Optionally also read `data-blocks`.
2. **Ingest (`/api/beacon`) and storage**: accept the new field and store it in ClickHouse alongside `pt`, so the dashboard can split Core Web Vitals into cacheable and uncacheable pages.

## Files

```
registration.php, composer.json
etc/module.xml, etc/config.xml, etc/acl.xml, etc/di.xml
etc/adminhtml/system.xml
Model/Config.php                       config reads, developer-mode gate
Model/Config/Source/ListBlocks.php     No / Yes / Developer mode only
Model/PageTypeResolver.php             action name -> page type
Model/CacheabilityInspector.php        isCacheable() + offending block names
ViewModel/PageMeta.php                 builds the tag attributes
view/frontend/layout/default.xml       adds the block to head.additional
view/frontend/templates/meta.phtml     renders the <meta> tags
```

## Licence

Copyright (c) 2026 Ben Wake. Free for store owners to use and modify on their own stores under the [PolyForm Internal Use License 1.0.0](LICENSE.md): you can't redistribute or sell it, and the copyright notice must be kept. This is not an open-source licence.
