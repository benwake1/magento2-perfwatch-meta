<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use PerfWatch\Meta\Model\Config\Source\ListBlocks;
use PerfWatch\Meta\Model\Config\Source\OrderValue;
use PerfWatch\Meta\Model\Config\Source\Release;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_SNIPPET_ENABLED = 'perfwatch_meta/snippet/enabled';
    public const XML_SNIPPET_URL = 'perfwatch_meta/snippet/url';
    public const XML_SNIPPET_RELEASE = 'perfwatch_meta/snippet/release';
    public const XML_SNIPPET_CSP = 'perfwatch_meta/snippet/csp';
    /** Content > Design > Configuration > HTML Head > Scripts and Style Sheets */
    public const XML_DESIGN_HEAD_INCLUDES = 'design/head/includes';
    public const XML_PAGE_TYPE_ENABLED = 'perfwatch_meta/page_type/enabled';
    public const XML_CACHEABLE_ENABLED = 'perfwatch_meta/page_cacheable/enabled';
    public const XML_CACHEABLE_LIST_BLOCKS = 'perfwatch_meta/page_cacheable/list_blocks';
    public const XML_CACHE_HEADER = 'perfwatch_meta/page_cacheable/server_timing';
    public const XML_CURRENCY_ENABLED = 'perfwatch_meta/currency/enabled';
    public const XML_STORE_ENABLED = 'perfwatch_meta/store/enabled';
    public const XML_RELEASE_TOKEN = 'perfwatch_meta/release/token';
    public const XML_RELEASE_SERVER = 'perfwatch_meta/release/server';
    public const XML_CONVERSION_ENABLED = 'perfwatch_meta/conversion/enabled';
    public const XML_CONVERSION_NAME = 'perfwatch_meta/conversion/name';
    public const XML_CONVERSION_VALUE = 'perfwatch_meta/conversion/value';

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
     * The site's deploy token from PerfWatch, still encrypted (default scope only).
     *
     * @return string
     */
    public function getEncryptedDeployToken(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_RELEASE_TOKEN);
    }

    /**
     * Where to send releases.
     *
     * The PerfWatch server set for them, else the one the default store view's
     * snippet loads from. Null when neither is set.
     *
     * @return string|null scheme://host[:port]
     */
    public function getReleaseServer(): ?string
    {
        $server = trim((string)$this->scopeConfig->getValue(self::XML_RELEASE_SERVER));
        if ($server !== '') {
            return $this->snippetUrl->origin($server);
        }
        $url = $this->snippetUrl->parse((string)$this->scopeConfig->getValue(self::XML_DESIGN_HEAD_INCLUDES))
            ?? $this->snippetUrl->parse((string)$this->scopeConfig->getValue(self::XML_SNIPPET_URL));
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
}
