<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use PerfWatch\Meta\Model\CacheabilityInspector;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\PageTypeResolver;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the meta tags. Only page-level inputs are used (action name, layout,
 * store config, the current currency): no session, customer or quote data, so
 * the output is safe to store in the full-page cache. The current currency is
 * part of Magento's HTTP context, so the full-page cache (built-in or Varnish)
 * already keeps a separate copy of each page per currency. The product type
 * and the filtered flag come from the product or the URL's filters, which the
 * full-page cache already keys on.
 */
class PageMeta implements ArgumentInterface
{
    /**
     * @param RequestInterface $request
     * @param Config $config
     * @param PageTypeResolver $pageTypeResolver
     * @param CacheabilityInspector $cacheabilityInspector
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param DesignInterface $design
     * @param Registry $registry
     * @param LayerResolver $layerResolver
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly PageTypeResolver $pageTypeResolver,
        private readonly CacheabilityInspector $cacheabilityInspector,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly DesignInterface $design,
        private readonly Registry $registry,
        private readonly LayerResolver $layerResolver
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

        foreach ($this->getDimensions() as $name => $value) {
            $tags[] = ['name' => 'perfwatch:dim:' . $name, 'content' => $value];
        }

        return $tags;
    }

    /**
     * The optional dimensions turned on in More Filters, by name. A product page
     * and a category page never share one, so a page carries at most four with
     * the store. Signed-in Shoppers adds the customer dimension in the browser,
     * which makes rum.js's five; turning one off leaves room for one of the site's own.
     *
     * @return array<string, string>
     */
    private function getDimensions(): array
    {
        $dims = [];
        $action = $this->getFullActionName();

        if ($action === 'catalog_product_view' && $this->config->isDimensionEnabled(Config::XML_DIM_PRODUCT_TYPE)) {
            $product = $this->registry->registry('current_product');
            if (is_object($product) && method_exists($product, 'getTypeId')) {
                $dims['product_type'] = (string)$product->getTypeId();
            }
        }

        if ($action === 'catalog_category_view' && $this->config->isDimensionEnabled(Config::XML_DIM_FILTERED)) {
            try {
                $filters = $this->layerResolver->get()->getState()->getFilters();
            } catch (\Throwable) {
                $filters = null; // no layer on this page: leave the dimension off rather than guess
            }
            if ($filters !== null) {
                $dims['filtered'] = $filters ? 'yes' : 'no';
            }
        }

        if ($this->config->isDimensionEnabled(Config::XML_DIM_LOCALE)) {
            $dims['locale'] = (string)$this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE);
        }

        if ($this->config->isDimensionEnabled(Config::XML_DIM_THEME)) {
            $dims['theme'] = (string)$this->design->getDesignTheme()->getCode();
        }

        return array_filter(
            array_map(static fn (string $v): string => mb_substr(trim($v), 0, 100), $dims),
            static fn (string $v): bool => $v !== ''
        );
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
