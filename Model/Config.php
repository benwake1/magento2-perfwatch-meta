<?php
declare(strict_types=1);

namespace BenWake\PerfWatchMeta\Model;

use BenWake\PerfWatchMeta\Model\Config\Source\ListBlocks;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PAGE_TYPE_ENABLED = 'perfwatch_meta/page_type/enabled';
    public const XML_CACHEABLE_ENABLED = 'perfwatch_meta/page_cacheable/enabled';
    public const XML_CACHEABLE_LIST_BLOCKS = 'perfwatch_meta/page_cacheable/list_blocks';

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
}
