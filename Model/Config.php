<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;
use PerfWatch\Meta\Model\Config\Source\ListBlocks;
use PerfWatch\Meta\Model\Config\Source\OrderValue;
use PerfWatch\Meta\Model\Config\Source\Release;

class Config
{
    public const XML_SNIPPET_ENABLED = 'perfwatch_meta/snippet/enabled';
    public const XML_SNIPPET_URL = 'perfwatch_meta/snippet/url';
    public const XML_SNIPPET_RELEASE = 'perfwatch_meta/snippet/release';
    public const XML_SNIPPET_CSP = 'perfwatch_meta/snippet/csp';
    public const XML_SNIPPET_LIVE_HOSTS = 'perfwatch_meta/snippet/live_hosts';
    /** Content > Design > Configuration > HTML Head > Scripts and Style Sheets */
    public const XML_DESIGN_HEAD_INCLUDES = 'design/head/includes';
    public const XML_PAGE_TYPE_ENABLED = 'perfwatch_meta/page_type/enabled';
    public const XML_CACHEABLE_ENABLED = 'perfwatch_meta/page_cacheable/enabled';
    public const XML_CACHEABLE_LIST_BLOCKS = 'perfwatch_meta/page_cacheable/list_blocks';
    public const XML_CACHE_HEADER = 'perfwatch_meta/page_cacheable/server_timing';
    public const XML_CURRENCY_ENABLED = 'perfwatch_meta/currency/enabled';
    public const XML_STORE_ENABLED = 'perfwatch_meta/store/enabled';
    public const XML_CUSTOMER_ENABLED = 'perfwatch_meta/customer/enabled';
    public const XML_RELEASE_TOKEN = 'perfwatch_meta/release/token';
    public const XML_RELEASE_SERVER = 'perfwatch_meta/release/server';
    public const XML_CONVERSION_ENABLED = 'perfwatch_meta/conversion/enabled';
    public const XML_CONVERSION_NAME = 'perfwatch_meta/conversion/name';
    public const XML_CONVERSION_VALUE = 'perfwatch_meta/conversion/value';
    public const XML_CONVERSION_HANDLES = 'perfwatch_meta/conversion/extra_handles';
    public const XML_SIGNALS_TIMINGS = 'perfwatch_meta/signals/timings';
    public const XML_SIGNALS_ADD_TO_CART = 'perfwatch_meta/signals/add_to_cart';
    public const XML_DIM_PRODUCT_TYPE = 'perfwatch_meta/dimensions/product_type';
    public const XML_DIM_FILTERED = 'perfwatch_meta/dimensions/filtered';
    public const XML_DIM_LOCALE = 'perfwatch_meta/dimensions/locale';
    public const XML_DIM_THEME = 'perfwatch_meta/dimensions/theme';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param State $appState
     * @param SnippetUrl $snippetUrl
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly State $appState,
        private readonly SnippetUrl $snippetUrl
    ) {
    }

    /**
     * Whether the module adds the snippet.
     *
     * @return bool
     */
    public function isSnippetEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SNIPPET_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The module's rum.js URL, or null when unset or invalid.
     *
     * Checked again here in case it was set with bin/magento config:set.
     *
     * @return string|null
     */
    public function getSnippetUrl(): ?string
    {
        $value = (string)$this->scopeConfig->getValue(self::XML_SNIPPET_URL, ScopeInterface::SCOPE_STORE);
        return $this->snippetUrl->parse($value);
    }

    /**
     * The hosts the module adds the snippet on, lower case; empty means every host.
     *
     * A staging copy of the live database keeps this setting but answers on another
     * host, so it sends nothing. Entries may be full URLs (only the host is kept) or
     * *.example.com for every subdomain.
     *
     * @return list<string>
     */
    public function getLiveHosts(): array
    {
        $value = strtolower((string)$this->scopeConfig->getValue(
            self::XML_SNIPPET_LIVE_HOSTS,
            ScopeInterface::SCOPE_STORE
        ));
        $hosts = [];
        foreach (preg_split('/[\s,]+/', $value) ?: [] as $entry) {
            $entry = (string)preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $entry);
            $host = (string)preg_replace('#[/:?].*$#', '', $entry);
            if ($host !== '') {
                $hosts[] = $host;
            }
        }
        return array_values(array_unique($hosts));
    }

    /**
     * Whether the snippet is added on this host: on the Live Hosts list, or there's no list.
     *
     * `*.example.com` matches any subdomain of example.com, not example.com itself.
     *
     * @param string $host the request's host, without the port
     * @return bool
     */
    public function isLiveHost(string $host): bool
    {
        $live = $this->getLiveHosts();
        if ($live === []) {
            return true;
        }
        $host = strtolower(rtrim($host, '.'));
        foreach ($live as $entry) {
            if ($entry === $host || (str_starts_with($entry, '*.') && str_ends_with($host, substr($entry, 1)))) {
                return true;
            }
        }
        return false;
    }

    /**
     * What the snippet sends as the release.
     *
     * @return string Release::NONE or Release::STATIC_VERSION
     */
    public function getSnippetRelease(): string
    {
        $value = (string)$this->scopeConfig->getValue(self::XML_SNIPPET_RELEASE, ScopeInterface::SCOPE_STORE);
        return $value === Release::STATIC_VERSION ? $value : Release::NONE;
    }

    /**
     * Whether the PerfWatch server is added to the Content Security Policy.
     *
     * @return bool
     */
    public function isCspWhitelistEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SNIPPET_CSP, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The rum.js URL the storefront actually loads.
     *
     * The one pasted into the design configuration's HTML head if there is one (the
     * module then adds nothing), otherwise this module's, when it's turned on.
     *
     * @return string|null
     */
    public function getLoadedSnippetUrl(): ?string
    {
        if ($this->isSnippetInDesignHead()) {
            return $this->snippetUrl->parse($this->getDesignHeadIncludes());
        }
        return $this->isSnippetEnabled() ? $this->getSnippetUrl() : null;
    }

    /**
     * Whether the snippet is already pasted into the design configuration's HTML head.
     *
     * Loading rum.js twice would send every page view twice, so the module then adds nothing.
     *
     * @return bool
     */
    public function isSnippetInDesignHead(): bool
    {
        return stripos($this->getDesignHeadIncludes(), '/rum.js') !== false;
    }

    /**
     * Content > Design > Configuration > HTML Head > Scripts and Style Sheets.
     *
     * @return string
     */
    private function getDesignHeadIncludes(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_DESIGN_HEAD_INCLUDES, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether pages get the page-type tag.
     *
     * @return bool
     */
    public function isPageTypeEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PAGE_TYPE_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether pages get the page-cacheable tag.
     *
     * @return bool
     */
    public function isCacheableEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CACHEABLE_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether the page-cacheable tag names the blocks that make a page uncacheable.
     *
     * @return bool
     */
    public function shouldListBlocks(): bool
    {
        $value = (int)$this->scopeConfig->getValue(self::XML_CACHEABLE_LIST_BLOCKS, ScopeInterface::SCOPE_STORE);
        if ($value === ListBlocks::YES) {
            return true;
        }
        if ($value === ListBlocks::DEVELOPER_ONLY) {
            return $this->appState->getMode() === State::MODE_DEVELOPER;
        }
        return false;
    }

    /**
     * Whether pages from the built-in full-page cache say HIT or MISS in a Server-Timing header.
     *
     * @return bool
     */
    public function isCacheHeaderEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CACHE_HEADER, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether pages carry the store view code as a PerfWatch dimension.
     *
     * @return bool
     */
    public function isStoreTagEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_STORE_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether pages tell PerfWatch if the shopper is signed in, as the "customer" dimension.
     *
     * @return bool
     */
    public function isCustomerTagEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CUSTOMER_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The site's deploy token from PerfWatch (default scope only). It's stored
     * encrypted, and etc/config.xml names its backend model, so Magento decrypts
     * it when it's read: decrypting it again here would garble it.
     *
     * @return string
     */
    public function getDeployToken(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_RELEASE_TOKEN);
    }

    /**
     * Where to send releases.
     *
     * The PerfWatch server set for them, else the one the module's snippet loads
     * from. Null when neither is set, or when the server set isn't https (it may
     * have been set with bin/magento config:set), since the deploy token goes with
     * every release. A snippet pasted into the HTML Head is not used: anyone who
     * can edit the design configuration could point it, and so the token, at
     * their own server.
     *
     * @return string|null scheme://host[:port]
     */
    public function getReleaseServer(): ?string
    {
        $server = trim((string)$this->scopeConfig->getValue(self::XML_RELEASE_SERVER));
        if ($server !== '') {
            return $this->snippetUrl->serverOrigin($server);
        }
        $url = $this->snippetUrl->parse((string)$this->scopeConfig->getValue(self::XML_SNIPPET_URL));
        return $url !== null ? $this->snippetUrl->origin($url) : null;
    }

    /**
     * Whether pages get the currency tag.
     *
     * @return bool
     */
    public function isCurrencyEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CURRENCY_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether the order success page gets the conversion tag.
     *
     * @return bool
     */
    public function isConversionEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CONVERSION_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * The conversion name, cleaned.
     *
     * Keeps the same characters PerfWatch keeps, so what's shown in admin matches the dashboard.
     *
     * @return string
     */
    public function getConversionName(): string
    {
        $name = (string)$this->scopeConfig->getValue(self::XML_CONVERSION_NAME, ScopeInterface::SCOPE_STORE);
        $name = trim(mb_substr((string)preg_replace('/[^\p{L}\p{N} _.:-]/u', '', $name), 0, 60));
        return $name !== '' ? $name : 'order';
    }

    /**
     * The order field sent as the conversion value.
     *
     * @return string an OrderValue constant
     */
    public function getConversionValueField(): string
    {
        $field = (string)$this->scopeConfig->getValue(self::XML_CONVERSION_VALUE, ScopeInterface::SCOPE_STORE);
        $allowed = [OrderValue::BASE_GRAND_TOTAL, OrderValue::GRAND_TOTAL, OrderValue::BASE_SUBTOTAL, OrderValue::NONE];
        return in_array($field, $allowed, true) ? $field : OrderValue::BASE_GRAND_TOTAL;
    }

    /**
     * Other pages that count as an order success page, as layout handles in lower case.
     *
     * For checkouts with their own success page (a payment module's, say). Each entry
     * is a full action name such as mymodule_checkout_success, or another handle the
     * page carries, such as cms_page_view_id_order-complete for one CMS page.
     *
     * @return list<string>
     */
    public function getExtraConversionHandles(): array
    {
        $value = strtolower((string)$this->scopeConfig->getValue(
            self::XML_CONVERSION_HANDLES,
            ScopeInterface::SCOPE_STORE
        ));
        $handles = [];
        foreach (preg_split('/[\s,]+/', $value) ?: [] as $entry) {
            if (preg_match('/^[a-z0-9_.-]+$/', $entry) === 1) {
                $handles[] = $entry;
            }
        }
        return array_values(array_unique($handles));
    }

    /**
     * Whether pages time Magento's own milestones (minicart, checkout, gallery) for PerfWatch.
     *
     * @return bool
     */
    public function isTimingsEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SIGNALS_TIMINGS, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether adding to the cart is sent to PerfWatch as a micro-conversion.
     *
     * @return bool
     */
    public function isAddToCartEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_SIGNALS_ADD_TO_CART, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether pages carry the given extra dimension.
     *
     * @param string $path one of the XML_DIM_* constants
     * @return bool
     */
    public function isDimensionEnabled(string $path): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE);
    }
}
