<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use PerfWatch\Meta\Model\CacheabilityInspector;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\PageTypeResolver;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the meta tags. Only page-level inputs are used (action name, layout,
 * store config, the current currency): no session, customer or quote data, so
 * the output is safe to store in the full-page cache. The current currency is
 * part of Magento's HTTP context, so the full-page cache (built-in or Varnish)
 * already keeps a separate copy of each page per currency.
 */
class PageMeta implements ArgumentInterface
{
    /**
     * @param RequestInterface $request
     * @param Config $config
     * @param PageTypeResolver $pageTypeResolver
     * @param CacheabilityInspector $cacheabilityInspector
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly PageTypeResolver $pageTypeResolver,
        private readonly CacheabilityInspector $cacheabilityInspector,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The page's meta tags.
     *
     * @param LayoutInterface $layout the page's layout, to check whether it can be cached
     * @return array<int, array<string, string>> attribute lists, one per <meta>
     */
    public function getTags(LayoutInterface $layout): array
    {
        $tags = [];

        if ($this->config->isPageTypeEnabled()) {
            $type = $this->pageTypeResolver->resolve($this->getFullActionName());
            $tags[] = ['name' => 'page-type', 'content' => $type];
        }

        if ($this->config->isCacheableEnabled()) {
            $cacheable = $this->cacheabilityInspector->isCacheable($layout);
            $tag = ['name' => 'page-cacheable', 'content' => $cacheable ? 'true' : 'false'];
            if (!$cacheable && $this->config->shouldListBlocks()) {
                $blocks = $this->cacheabilityInspector->getNonCacheableBlocks($layout);
                if ($blocks) {
                    $tag['data-blocks'] = implode(',', $blocks);
                }
            }
            $tags[] = $tag;
        }

        if ($this->config->isCurrencyEnabled()) {
            $store = $this->storeManager->getStore();
            $currency = $store instanceof Store ? (string)$store->getCurrentCurrencyCode() : '';
            if (preg_match('/^[A-Z]{3}$/', $currency)) {
                $tags[] = ['name' => 'perfwatch-currency', 'content' => $currency];
            }
        }

        if ($this->config->isStoreTagEnabled()) {
            $code = (string)$this->storeManager->getStore()->getCode();
            if ($code !== '') {
                $tags[] = ['name' => 'perfwatch:dim:store', 'content' => $code];
            }
        }

        return $tags;
    }

    /**
     * The route_controller_action name, as layout handles use it.
     *
     * @return string empty outside an HTTP request
     */
    private function getFullActionName(): string
    {
        return $this->request instanceof HttpRequest ? (string)$this->request->getFullActionName() : '';
    }
}
