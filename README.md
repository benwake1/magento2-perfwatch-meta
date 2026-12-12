# PerfWatch_Meta

A Magento 2 module for PerfWatch RUM. It can load the PerfWatch snippet from the admin (with a switch to turn it on or off per store view), and it adds meta tags to the `<head>` of frontend pages. Every page gets:

```html
<meta name="page-type" content="product">
<meta name="page-cacheable" content="true">
<meta name="perfwatch-currency" content="EUR">
<meta name="perfwatch:dim:store" content="default">
<meta name="perfwatch:dim:locale" content="en_GB">
<meta name="perfwatch:dim:theme" content="Magento/luma">
```

Product pages add `perfwatch:dim:product_type` (`simple`, `configurable` and so on) and category pages add `perfwatch:dim:filtered` (`yes` when layered navigation filters are applied).

and the order success page also gets:

```html
<meta name="perfwatch-conversion" content="order" data-value="49.99" data-currency="GBP">
```

PerfWatch's `rum.js` reads all of them: `page-type` becomes the **Page type** filter, `page-cacheable` the **Full-page cache** filter, `perfwatch-currency` the **Currency** filter, the `perfwatch:dim:*` tags custom filters (store view, locale, theme, product type, filtered category), and `perfwatch-conversion` marks the visit as converted for the **Conversions** page (see [What PerfWatch does with it](#what-perfwatch-does-with-it)).

Requires Magento 2.4.6+ (PHP 8.2+) with `Magento_Csp` enabled, as it is by default. Works with Luma, Blank and Hyvä, since all of them render the `head.additional` block.

It also adds:

- A `Server-Timing: fpc;desc=HIT|MISS` header to pages from Magento's built-in full-page cache, with `app;dur` on a miss.
- A small script that times Magento's own parts of the page (customer data, mini cart, checkout, gallery, swatches) and reports add to cart as a micro-conversion.
- A `bin/magento perfwatch:release` command that marks a deploy in PerfWatch.

## Install

### With Composer (recommended)

From the Magento root:

```bash
composer require perfwatch/module-meta
bin/magento module:enable PerfWatch_Meta
bin/magento setup:upgrade
bin/magento cache:flush
```

In production mode, also run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy` after `setup:upgrade`, as you would for any module.

Composer installs the latest release, `^1.7` for example, so `composer update perfwatch/module-meta` gets fixes and new settings but never a breaking change. Releases are listed on [Packagist](https://packagist.org/packages/perfwatch/module-meta) and on the repository's Releases page. Each one says what changed.

<details>
<summary>Without Packagist: straight from GitHub</summary>

If your Composer setup only allows packages you've listed, or you want a branch that isn't released yet, add the repository yourself. GitHub's public API is rate-limited without a token, so a CI build may need `composer config --global github-oauth.github.com <token>`.

```bash
composer config repositories.perfwatch-meta vcs https://github.com/getperfwatch/magento2-perfwatch-meta
composer require perfwatch/module-meta            # the latest release
composer require perfwatch/module-meta:dev-main   # or the main branch, unreleased
```

</details>

### Without Composer

Copy a release into `app/code/PerfWatch/Meta` (use the latest version from the Releases page in place of `v1.7.1`), then run the same `bin/magento` commands as above:

```bash
mkdir -p app/code/PerfWatch/Meta
curl -fsSL https://github.com/getperfwatch/magento2-perfwatch-meta/archive/refs/tags/v1.7.1.tar.gz \
  | tar -xz --strip-components=1 -C app/code/PerfWatch/Meta
```

To try the unreleased main branch instead, change `tags/v1.7.1` to `heads/main`. Updating this way means copying it over again. With Composer, it's one command.

### Requirements

- Magento Open Source or Adobe Commerce 2.4.6 or later, or Mage-OS. Tested end to end on 2.4.8.
- PHP 8.2 or later. CI runs on PHP 8.2, 8.3 and 8.4.
- `Magento_Csp` enabled, as it is by default.
- A PerfWatch server, with a site added for the store. The site's Install page gives the snippet.

### Updating and removing

```bash
composer update perfwatch/module-meta
bin/magento setup:upgrade && bin/magento cache:flush
```

In production mode, run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy` after `setup:upgrade` here too, or the store keeps the old compiled code.

To remove it, run `bin/magento module:disable PerfWatch_Meta`, then `composer remove perfwatch/module-meta` and `bin/magento setup:upgrade`. Its settings stay in `core_config_data` under `perfwatch_meta/`. They're harmless, but you can delete them.

After removing it, or moving between Composer and `app/code`, reload PHP-FPM (for example `sudo systemctl reload php8.3-fpm`) or flush OPcache however your host does it. Servers with `opcache.validate_timestamps=0`, common in production, otherwise keep loading the old file list and look for the module where it no longer is, and every page fails with an error until PHP-FPM is reloaded. Most deploy tools already reload it.

To check it, view the source of any page and look in `<head>`:

```bash
curl -s https://your-store.test/ | grep -E 'name="(page-type|page-cacheable|perfwatch-currency)"|rum\.js'
```

The conversion tag only appears after a real order, so check it by placing a test order and viewing the source of the success page.

## Configuration

**Stores > Configuration > PerfWatch > Tracking** (default, website and store view scope):

| Setting | Default | What it does |
|---|---|---|
| Tracking Snippet > Add the Snippet | No | Loads PerfWatch's `rum.js` on every frontend page |
| Tracking Snippet > Snippet | | The line from the site's Install page in PerfWatch, or just its URL. Only the `rum.js` URL is saved |
| Tracking Snippet > Live Hosts | | Only add the snippet on these hosts, one per line (`*.example.com` for every subdomain, but not `example.com` itself: list that too if the store answers there). Empty adds it everywhere |
| Tracking Snippet > Status | | Not a setting: says whether PerfWatch is receiving page views from this scope's snippet, asked when the page opens |
| Tracking Snippet > Release | Don't send a release | Or the static content version, which changes on each deploy, sent as `data-release` |
| Tracking Snippet > Allow PerfWatch in the Content Security Policy | Yes | Adds the PerfWatch server to `script-src` and `connect-src` |
| Page Type Tag > Enabled | Yes | Outputs `<meta name="page-type">` |
| Page Cacheable Tag > Enabled | Yes | Outputs `<meta name="page-cacheable">` |
| Page Cacheable Tag > List Non-cacheable Blocks | Developer mode only | When the page isn't cacheable, adds `data-blocks="block.a,block.b"` naming the offending blocks |
| Page Cacheable Tag > Cache Hit Header | Yes | Adds `Server-Timing: fpc;desc=HIT` or `MISS` to pages from the built-in full-page cache, with `app;dur` (how long Magento took) on a `MISS` |
| Currency Tag > Enabled | Yes | Outputs `<meta name="perfwatch-currency">` with the currency the visitor is shopping in |
| Store View Tag > Enabled | Yes | Outputs `<meta name="perfwatch:dim:store">` with the store view code |
| More Filters > Product Type | Yes | `perfwatch:dim:product_type` on product pages: `simple`, `configurable`, `bundle` and so on |
| More Filters > Filtered Category | Yes | `perfwatch:dim:filtered` on category pages: `yes` when layered navigation filters are applied, otherwise `no` |
| More Filters > Locale | Yes | `perfwatch:dim:locale`: the store view's locale, such as `en_GB` |
| More Filters > Theme | Yes | `perfwatch:dim:theme`: the theme code, such as `Magento/luma` or `Hyva/default`. Useful while moving to a new theme |
| Signed-in Shoppers > Enabled | Yes | Sends the `customer` dimension, `signed-in` or `guest`, worked out in the browser |
| Conversion Tag > Enabled | Yes | Outputs `<meta name="perfwatch-conversion">` on the order success page |
| Conversion Tag > Conversion Name | `order` | The name shown on the PerfWatch Conversions page |
| Conversion Tag > Order Value | Grand total, base currency | Sent as `data-value`. Also: subtotal in base currency, grand total in the currency the customer paid in, or no value |
| Conversion Tag > Other Success Pages | | Full action names, one per line, of other pages a checkout finishes on, such as `paypal_express_success`. See [How conversions are marked](#how-conversions-are-marked) |
| Magento Timings and Add to Cart > Magento Timings | Yes | Sends `magento.customer_data`, `magento.minicart`, `magento.checkout`, `magento.checkout_step`, `magento.gallery` and `magento.swatches` timings. See [Magento timings and add to cart](#magento-timings-and-add-to-cart) |
| Magento Timings and Add to Cart > Add to Cart Conversions | Yes | Sends the micro-conversion `micro:add_to_cart` when an item is added to the cart |

Default scope only:

| Setting | What it does |
|---|---|
| Releases > Deploy Token | The site's deploy token from PerfWatch's Install page, for `perfwatch:release`. Stored encrypted. PerfWatch gives each site its own token, so with more than one website see [More than one website](#more-than-one-website) |
| Releases > PerfWatch Server | Where to send releases, when the snippet isn't set in this module's settings (a snippet pasted into the HTML Head isn't used for this). Must be https, since the deploy token is sent to it |

PerfWatch keeps at most 5 custom filters per page view, counting the store view tag and **Signed-in Shoppers**. A product or category page with every filter on uses all 5: store view, locale, theme, product type or filtered category, and customer. To leave room for a filter of your own, turn one of them off. Values are cut to 100 characters.

Flush the full-page cache after changing these settings, because cached pages keep the tags they were rendered with.

## Adding the snippet from the admin

Paste the snippet from PerfWatch's Install page into **Tracking Snippet > Snippet**, set **Add the Snippet** to Yes and flush the cache. The module renders the tag itself:

```html
<script async src="https://perf.example.com/rum.js?key=..." data-release="1732701234"></script>
```

- **Only the URL is kept.** On save the module takes the `src` out of what you pasted, checks it's an https `…/rum.js` URL with a site key (http is allowed for `localhost`, `127.0.0.1` and `.test` hosts), and keeps only the options `rum.js` reads (`key`, `sample`, `conv`, `console`, `spa`, `endpoint`). An `endpoint` must be a full https URL too, or it's dropped. Anything else pasted never reaches the storefront.
- **Nothing to paste again.** Sample rate, Track conversions, Console messages and Single-page app come from PerfWatch's site settings along with `rum.js` itself, and stores pick up a change within about five minutes. Older snippets with `&sample=` or `&conv=1` in them still work; the site's settings win.
- **Never counted twice.** If the snippet is still pasted into **Content > Design > Configuration > HTML Head > Scripts and Style Sheets** for that store view, the module adds nothing. Remove it from there (and from any theme file such as `default_head_blocks.xml`, which the module can't see) to switch over.
- **Staging copies send nothing.** Set **Live Hosts** to the live store's host names. A staging or development copy of the live database keeps the setting but answers on another host, so the module leaves the tag out there and no page views leave the browser. PerfWatch also drops page views from subdomains named like a staging copy (`staging.`, `dev.`, `uat.`, `test.`, `preview.`, `demo.`) and from the site's staging hosts, unless the site's **Count page views from** setting lists them. A copy that answers on the live host name itself (a hosts-file override, say) can't be told apart: turn **Add the Snippet** off there.
- **One site per store view.** Set the snippet at store view scope when store views are separate sites in PerfWatch.
- **Full-page cache safe.** The tag only depends on store config, the deployed static version and the host, so it's the same for every visitor. The host is part of every full-page cache key (built-in and Varnish).
- **Content Security Policy.** Magento 2.4.7 and later enforce the policy on the checkout page, which blocks a script from a host that isn't allowed, so without this the checkout's page views are lost. The module adds the PerfWatch server to `script-src` (and to `connect-src`, for the beacon) whenever the snippet is loaded, whether by this module or from the HTML Head. Turn it off if you'd rather list the host in your own `csp_whitelist.xml`.

## How the page type is worked out

The module takes the request's full action name (`route_controller_action`, which is also the page's most specific layout handle) and maps it:

1. **Exact match** from the `exactMap` list.
2. Otherwise the **longest matching prefix** from the `prefixMap` list.
3. Otherwise the **full action name itself**, e.g. `sales_guest_form`.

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
| `contact_index_index` | `contact` |
| `customer_account_login` | `login` |
| `customer_account_create` | `register` |
| `catalog_product_compare_*` | `compare` |
| `customer_*`, `sales_order_*`, `wishlist_*`, `review_customer_*`, `newsletter_manage_*`, `vault_cards_*`, `downloadable_customer_*` | `account` |
| anything else | the full action name |

A product or category that doesn't exist is forwarded to `cms_noroute_index`, so it reports as `404`.

### Extending the mapping

Both lists are `di.xml` array arguments on `PerfWatch\Meta\Model\PageTypeResolver`. Magento merges array arguments across modules, so another module can add or override entries in its own `etc/di.xml` (add `PerfWatch_Meta` to that module's `<sequence>` so its entries win):

```xml
<type name="PerfWatch\Meta\Model\PageTypeResolver">
    <arguments>
        <argument name="exactMap" xsi:type="array">
            <item name="sales_guest_form" xsi:type="string">order_lookup</item>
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

## How conversions are marked

On `checkout_onepage_success` the module reads the order just placed from the checkout session (the same order Magento's own success page shows) and outputs the conversion name, the chosen order total and that total's currency: the base currency for the base totals, the order currency for "Grand total, currency the customer paid in". On `multishipping_checkout_success` it outputs the name only, because that checkout places several orders at once.

Only the name, the number and the currency code are sent: no order ID, customer, email or items.

PerfWatch keeps a separate total per currency and never adds them together. The **Currency** filter uses `perfwatch-currency` from the page the visit started on, which is the currency the visitor was browsing in. A visitor browsing in EUR on a GBP-base store is filtered as EUR, and their order value shows under GBP with the default setting.

### Other success pages

Some payment modules finish the checkout on their own page instead of `checkout/onepage/success`. List those pages' full action names in **Conversion Tag > Other Success Pages**, one per line:

```
paypal_express_success
amazon_payv2_checkout_success
```

To find a page's full action name, look at the `<body>` classes on that page: one of them is the full action name with `_` turned into `-` (`paypal-express-success`).

Any other layout handle the page carries works too, such as `cms_page_view_id_order-complete` for one CMS page. Keep to handles that only the success page has: a broad one such as `cms_page_view` is on every CMS page, the home page included, and would stop all of them being cached.

The module adds a `perfwatch_conversion` layout handle to those pages, which carries the same conversion block as the standard success page. That block is `cacheable="false"`, so **a listed page is never full-page cached**: list only pages a visitor sees once, after paying. The order is read from the checkout session in the same way. Unlike Magento's own success page, these pages don't check that an order was just placed, so the tag is only added when the session has one: a module that doesn't set the last order there sends no conversion.

Each order is counted once per session, on whichever success page shows it first. A refresh, the back button, or a payment module's page followed by Magento's own success page doesn't count it again.

It only counts in PerfWatch once **Track conversions** is turned on for the site (Site settings); the snippet doesn't change, and stores pick it up within about five minutes. Without it, PerfWatch can't link the success page to where the visit started, and drops the conversion.

## Cache hits and misses

With Magento's built-in full-page cache, pages get a `Server-Timing` header that `rum.js` sends with the page view, so PerfWatch can split TTFB and LCP into cache hits and misses:

- `fpc;desc=HIT`: served from the cache.
- `fpc;desc=MISS, app;dur=412`: rendered now and stored for next time. `app;dur` is how long Magento took to build the page, in milliseconds, so PerfWatch can tell slow PHP from a slow network. The header is added after the page is stored, so it never ends up in the cache.
- No header: a page the cache doesn't store (not public, or not a 200 or 404). Its `page-cacheable` tag says why.

With Varnish the built-in cache doesn't run, so set the header in `vcl_deliver` instead:

```vcl
if (obj.hits > 0) {
    set resp.http.Server-Timing = if(resp.http.Server-Timing, resp.http.Server-Timing ", ", "") "varnish;desc=HIT";
} else {
    set resp.http.Server-Timing = if(resp.http.Server-Timing, resp.http.Server-Timing ", ", "") "varnish;desc=MISS";
}
```

This adds to any `Server-Timing` the page already has rather than replacing it. Magento's own `varnish:vcl:generate` takes the backend from its options, not from the settings saved with `config:set`, so pass `--backend-host` and `--backend-port` when the web server isn't on `localhost:8080`.

On Fastly (Adobe Commerce Cloud), add a custom VCL snippet of type `deliver`. Fastly's own `x-cache` says whether its edge had the page:

```vcl
if (fastly_info.state ~ "^(HIT|HIT-STALE|HIT-SYNTH)") {
    set resp.http.Server-Timing = if(resp.http.Server-Timing, resp.http.Server-Timing ", ", "") "cdn-cache;desc=HIT";
} else {
    set resp.http.Server-Timing = if(resp.http.Server-Timing, resp.http.Server-Timing ", ", "") "cdn-cache;desc=MISS";
}
```

Any other CDN can add its own the same way, such as `cdn-cache;desc=HIT`; PerfWatch keeps the CDN and server results apart. Browsers only expose `Server-Timing` to `rum.js` for the page's own response, and a CDN that strips the header hides it: check it reaches the browser with `curl -sI https://your-store.test/ | grep -i server-timing`.

On a store with more than one website, expect more misses on the websites that aren't the default. A first visit with no cookies gets the default website's cache key, so Magento renders and stores that page again rather than serving it from the cache. Repeat visits, once the visitor has the `X-Magento-Vary` cookie, are hits as normal.

## Magento timings and add to cart

A small inline script (`perfwatch.signals`, on the `default` handle) measures when Magento's own parts of the page are ready, as `performance.measure` entries that `rum.js` sends with the page view:

| Timing | When |
|---|---|
| `magento.customer_data` | Customer data (the private content sections) has loaded |
| `magento.minicart` | The mini cart has its contents |
| `magento.checkout` | The checkout has finished loading |
| `magento.checkout_step` | The payment step has loaded |
| `magento.gallery` | The product gallery's first image has loaded |
| `magento.swatches` | Swatches are ready |

Each is the time since the page started loading. It works on Luma and Blank (through RequireJS and Magento's own events) and on Hyvä (through its `private-content-loaded` event and Alpine). A timing that doesn't apply to a page is simply not sent. PerfWatch keeps at most 10 timings per page view.

With **Add to Cart Conversions** on, adding an item to the cart (Luma's `ajax:addToCart` event, or the cart's item count going up on Hyvä, compared across all the visitor's tabs so one add is counted once) sends the micro-conversion `micro:add_to_cart`, so the Conversions page can compare how fast pages were for visitors who added to the cart. Like orders, it only counts once **Track conversions** is on for the site.

## Marking releases

Run this at the end of a deploy, after `setup:static-content:deploy`:

```bash
bin/magento perfwatch:release                # named after the static content version
bin/magento perfwatch:release v1.42.0 --note="Checkout refactor"
```

On Adobe Commerce Cloud, add it to the `post_deploy` hook in `.magento.app.yaml` and set `PERFWATCH_DEPLOY_TOKEN` as a sensitive environment variable:

```yaml
hooks:
    post_deploy: |
        php ./bin/magento perfwatch:release || true
```

From CI, for example a GitHub Actions step that runs on the server after the deploy:

```yaml
- name: Mark the release in PerfWatch
  env:
    PERFWATCH_DEPLOY_TOKEN: ${{ secrets.PERFWATCH_DEPLOY_TOKEN }}
  continue-on-error: true
  run: bin/magento perfwatch:release "${GITHUB_SHA::7}" --note="${{ github.event.head_commit.message }}"
```

The command exits with 1 when it can't mark the release (no token, PerfWatch unreachable, token turned down). `|| true`, or `continue-on-error: true` in GitHub Actions, keeps that from failing the deploy.

It posts to PerfWatch's `/api/deploys`, so the charts show where the release went out and its release page compares before and after (and runs an accessibility scan, if the site asks for one). The token comes from `--token`, then the `PERFWATCH_DEPLOY_TOKEN` environment variable, then **Releases > Deploy Token**. The server comes from `--server`, then **Releases > PerfWatch Server**, then the URL in **Tracking Snippet > Snippet**. A snippet pasted into the HTML Head is never used here, since anyone who can edit the design configuration could point it, and so the token, at another server. It must be https (http is allowed only for `localhost`, `127.0.0.1` and `.test` hosts), because the token is sent with the release. Without a name, the release is the static content version, the same value **Tracking Snippet > Release** puts on page views. Running it twice without a new static content version records the same release twice, so give it a name (such as the commit) when you deploy without `setup:static-content:deploy`.

### More than one website

PerfWatch gives each site its own deploy token, but **Releases > Deploy Token** and **Releases > PerfWatch Server** are default scope only. With one PerfWatch site per Magento website, run the command once per site, each with its own token, and keep the tokens as CI secrets:

```bash
bin/magento perfwatch:release "$RELEASE" --token="$PERFWATCH_TOKEN_UK"
bin/magento perfwatch:release "$RELEASE" --token="$PERFWATCH_TOKEN_DE"
```

The server falls back to the snippet at default scope only, so when the snippet is set per website, set **Releases > PerfWatch Server** (or pass `--server`), or the command stops with "No https PerfWatch server".

## Full-page cache safety

- The tags come from a plain template block (`perfwatch.meta`) inside `head.additional`, added on the `default` handle. They're rendered into the HTML that gets cached, so cached hits carry the tags without extra work.
- The block has no `cacheable="false"`, no `ttl` (so no ESI) and isn't private content. The module never makes a page uncacheable.
- It only uses page-level inputs: the action name, the layout, store config, the store view and the current currency. It doesn't read the session, customer or quote, so a cached copy is correct for every visitor. The current currency is part of Magento's HTTP context, so the full-page cache (built-in or Varnish) already keeps one copy of each page per currency.
- The `perfwatch:dim:*` filters come from the page (product type, layered navigation state), the store view's locale and its theme, all of which are the same for every visitor of a cached URL.
- The signals script (`perfwatch.signals`) is the same text on every page and reads nothing on the server; everything it measures happens in the browser.
- The conversion tag is the one exception: it reads the checkout session, so it's a separate block (`perfwatch.conversion`) that is only added on the success page layout handles. Magento never caches success pages, and the block is also `cacheable="false"` as a safety net, so an order total can never be stored in the full-page cache. Pages listed in **Other Success Pages** get the same block, so they stop being cached too; that is why the list should only hold pages shown after an order.

## What PerfWatch does with it

- **Full-page cache filter**: every dashboard page can be narrowed to `cacheable` or `not cacheable` page views.
- **Full-page cache split** on each metric page shows the p75 for both groups. It appears once a site sends the tag.
- **Signed-in or guest**: the `customer` dimension is a filter on every dashboard page, so you can compare shoppers who are signed in with guests. Signed-in pages often run blocks that guests don't. The module works it out in the browser from Magento's customer data (Luma and Blank through `customer-data`, Hyvä through its `private-content-loaded` event), so the cached HTML stays the same for everyone. It uses one of the five custom dimensions PerfWatch allows.
- **Currency filter**: every dashboard page can be narrowed to visitors shopping in one currency. It appears once page views carry at least two currencies.
- **Conversions page**: visits are grouped by how fast their first page was (LCP, INP, CLS, TTFB) and compared on how often they reached the success page.
- **Overview insight**: when at least 5% of page views can't be cached and their TTFB p75 is more than 1.5× that of cacheable pages, the overview flags it and links to those page views.

Page views from before the module was installed show as "(not set)".

## Files

```
registration.php, composer.json
etc/module.xml, etc/config.xml, etc/acl.xml, etc/di.xml
etc/adminhtml/system.xml, etc/frontend/di.xml
Model/Config.php                       config reads, developer-mode gate
etc/frontend/events.xml                adds the conversion handle to Other Success Pages
Observer/AddConversionHandle.php       the perfwatch_conversion handle
Model/Config/Source/ListBlocks.php     No / Yes / Developer mode only
Model/Config/Source/OrderValue.php     which order total is the conversion value
Model/Config/Source/Release.php        what the snippet sends as the release
Model/Config/Backend/Snippet.php       keeps only the rum.js URL from what's pasted
Model/Config/Backend/Server.php        keeps only an https origin for Releases > PerfWatch Server
Model/SnippetUrl.php                   parses and checks the rum.js URL
Model/Csp/SnippetPolicyCollector.php   adds PerfWatch to the Content Security Policy
Model/PageTypeResolver.php             action name -> page type
Model/RumStatus.php                    asks PerfWatch whether page views are arriving
Block/Adminhtml/System/Config/Status.php  the Status line in the admin
Plugin/PageCache/ServerTiming.php      Server-Timing HIT / MISS on the built-in full-page cache
Console/Command/Release.php            bin/magento perfwatch:release
Model/CacheabilityInspector.php        isCacheable() + offending block names
ViewModel/PageMeta.php                 builds the page-type, page-cacheable, currency and perfwatch:dim:* tags
ViewModel/Signals.php                  builds the Magento timings and add to cart script
ViewModel/Conversion.php               builds the conversion tag from the last order, once per order
ViewModel/Snippet.php                  builds the rum.js <script> tag
ViewModel/Customer.php                 the script that sends signed-in or guest
view/frontend/layout/default.xml       adds the meta, snippet, signals and customer blocks to head.additional
view/frontend/layout/checkout_onepage_success.xml, multishipping_checkout_success.xml
                                       add the conversion block on success pages
view/frontend/layout/perfwatch_conversion.xml  the conversion block on Other Success Pages
view/frontend/templates/meta.phtml     renders the page <meta> tags
view/frontend/templates/signals.phtml  renders the Magento timings script
view/frontend/templates/conversion.phtml renders the conversion <meta> tag
view/frontend/templates/snippet.phtml  renders the rum.js <script> tag
view/frontend/templates/customer.phtml renders that script (with a CSP nonce or hash)
```

## Development

The unit tests run without a Magento install: Composer pulls the Magento framework packages from the public [Mage-OS mirror](https://mirror.mage-os.org/), so no Marketplace keys are needed.

```bash
composer install '--ignore-platform-req=ext-*'
composer test      # PHPUnit, Test/Unit
composer lint      # Magento's coding standard, warnings included
composer analyse   # PHPStan, level 6
```

GitHub Actions runs all three on PHP 8.2, 8.3 and 8.4 (`.github/workflows/ci.yml`). They must pass before a pull request merges into `main` (see [`.github/rulesets`](.github/rulesets/README.md)).

### Releasing

Versions come from Git tags, not from `composer.json`, and Packagist picks up a new tag by itself. Follow [semantic versioning](https://semver.org): a new setting or feature is a minor version, a fix is a patch, and anything that breaks an existing install is a major version.

```bash
git switch main && git pull
git tag -a v1.5.0 -m "v1.5.0"
git push origin v1.5.0
gh release create v1.5.0 --generate-notes
```

Tags can't be moved or deleted once pushed (the `release tags` ruleset), so check `main` is green first.

## Licence

Copyright (c) 2026 Ben Wake. Free for store owners to use and modify on their own stores under the [PolyForm Internal Use License 1.0.0](LICENSE.md): you can't redistribute or sell it, and the copyright notice must be kept. This is not an open-source licence.
