<?php
declare(strict_types=1);

namespace BenWake\PerfWatchMeta\ViewModel;

use BenWake\PerfWatchMeta\Model\CacheabilityInspector;
use BenWake\PerfWatchMeta\Model\Config;
use BenWake\PerfWatchMeta\Model\PageTypeResolver;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Builds the meta tags. Only page-level inputs are used (action name, layout,
 * store config): no session, customer or quote data, so the output is safe to
 * store in the full-page cache.
 */
class PageMeta implements ArgumentInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly PageTypeResolver $pageTypeResolver,
        private readonly CacheabilityInspector $cacheabilityInspector
    ) {
    }

    /**
     * @return array<int, array<string, string>> attribute lists, one per <meta>
     */
    public function getTags(LayoutInterface $layout): array
    {
        $tags = [];

        if ($this->config->isPageTypeEnabled()) {
            $tags[] = ['name' => 'page-type', 'content' => $this->pageTypeResolver->resolve($this->getFullActionName())];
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

        return $tags;
    }

    private function getFullActionName(): string
    {
        if ($this->request instanceof HttpRequest) {
            return (string)$this->request->getFullActionName();
        }
        return implode('_', array_filter([
            $this->request->getRouteName(),
            $this->request->getControllerName(),
            $this->request->getActionName(),
        ]));
    }
}
