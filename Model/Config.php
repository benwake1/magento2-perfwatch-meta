<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use PerfWatch\Meta\Model\Config\Source\ListBlocks;
use PerfWatch\Meta\Model\Config\Source\OrderValue;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PAGE_TYPE_ENABLED = 'perfwatch_meta/page_type/enabled';
    public const XML_CACHEABLE_ENABLED = 'perfwatch_meta/page_cacheable/enabled';
    public const XML_CACHEABLE_LIST_BLOCKS = 'perfwatch_meta/page_cacheable/list_blocks';
    public const XML_CURRENCY_ENABLED = 'perfwatch_meta/currency/enabled';
    public const XML_CONVERSION_ENABLED = 'perfwatch_meta/conversion/enabled';
    public const XML_CONVERSION_NAME = 'perfwatch_meta/conversion/name';
    public const XML_CONVERSION_VALUE = 'perfwatch_meta/conversion/value';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly State $appState
    ) {
    }

    public function isPageTypeEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PAGE_TYPE_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    public function isCacheableEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CACHEABLE_ENABLED, ScopeInterface::SCOPE_STORE);
    }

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

    public function isCurrencyEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CURRENCY_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    public function isConversionEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_CONVERSION_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /** The same characters PerfWatch keeps, so what's shown in admin matches the dashboard. */
    public function getConversionName(): string
    {
        $name = (string)$this->scopeConfig->getValue(self::XML_CONVERSION_NAME, ScopeInterface::SCOPE_STORE);
        $name = trim(mb_substr((string)preg_replace('/[^\p{L}\p{N} _.:-]/u', '', $name), 0, 60));
        return $name !== '' ? $name : 'order';
    }

    public function getConversionValueField(): string
    {
        $field = (string)$this->scopeConfig->getValue(self::XML_CONVERSION_VALUE, ScopeInterface::SCOPE_STORE);
        $allowed = [OrderValue::BASE_GRAND_TOTAL, OrderValue::GRAND_TOTAL, OrderValue::BASE_SUBTOTAL, OrderValue::NONE];
        return in_array($field, $allowed, true) ? $field : OrderValue::BASE_GRAND_TOTAL;
    }
}
