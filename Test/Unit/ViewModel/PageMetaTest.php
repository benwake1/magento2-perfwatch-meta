<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\Layer\State as LayerState;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PerfWatch\Meta\Model\CacheabilityInspector;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\PageTypeResolver;
use PerfWatch\Meta\ViewModel\PageMeta;
use PHPUnit\Framework\TestCase;

class PageMetaTest extends TestCase
{
    /**
     * Tags with only the currency and store view turned on.
     *
     * @return array<int, array<string, string>>
     */
    private function tags(bool $store, string $currency = 'GBP', string $code = 'uk'): array
    {
        $config = $this->createMock(Config::class);
        $config->method('isCurrencyEnabled')->willReturn(true);
        $config->method('isStoreTagEnabled')->willReturn($store);
        $storeModel = $this->createMock(Store::class);
        $storeModel->method('getCurrentCurrencyCode')->willReturn($currency);
        $storeModel->method('getCode')->willReturn($code);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($storeModel);
        return $this->meta($config, $storeManager)->getTags($this->createMock(LayoutInterface::class));
    }

    /**
     * A PageMeta whose other inputs are mocks.
     *
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param string $action the full action name of the request
     * @param Registry|null $registry
     * @param LayerResolver|null $layerResolver
     * @return PageMeta
     */
    private function meta(
        Config $config,
        StoreManagerInterface $storeManager,
        string $action = 'cms_index_index',
        ?Registry $registry = null,
        ?LayerResolver $layerResolver = null
    ): PageMeta {
        $request = $this->createMock(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($action);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([['general/locale/code', 'store', null, 'en_GB']]);
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getCode')->willReturn('Hyva/default');
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        return new PageMeta(
            $request,
            $config,
            new PageTypeResolver(),
            $this->createMock(CacheabilityInspector::class),
            $storeManager,
            $scopeConfig,
            $design,
            $registry ?? $this->createMock(Registry::class),
            $layerResolver ?? $this->createMock(LayerResolver::class)
        );
    }

    /**
     * The dimension tags on a page with the given dimensions turned on.
     *
     * @param string[] $enabled XML_DIM_* paths to turn on
     * @param string $action the full action name of the request
     * @param Registry|null $registry
     * @param LayerResolver|null $layerResolver
     * @return array<string, string> dimension name => value
     */
    private function dims(
        array $enabled,
        string $action,
        ?Registry $registry = null,
        ?LayerResolver $layerResolver = null
    ): array {
        $config = $this->createMock(Config::class);
        $config->method('isDimensionEnabled')->willReturnCallback(
            static fn (string $path): bool => in_array($path, $enabled, true)
        );
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->createMock(Store::class));
        $dims = [];
        $tags = $this->meta($config, $storeManager, $action, $registry, $layerResolver)
            ->getTags($this->createMock(LayoutInterface::class));
        foreach ($tags as $tag) {
            if (str_starts_with($tag['name'], 'perfwatch:dim:')) {
                $dims[substr($tag['name'], 14)] = $tag['content'];
            }
        }
        return $dims;
    }

    /**
     * A layer resolver whose layer has the given number of applied filters.
     *
     * @param int $count
     * @return LayerResolver
     */
    private function layerWithFilters(int $count): LayerResolver
    {
        $state = $this->createMock(LayerState::class);
        $state->method('getFilters')->willReturn(array_fill(0, $count, 'filter'));
        $layer = $this->createMock(Layer::class);
        $layer->method('getState')->willReturn($state);
        $resolver = $this->createMock(LayerResolver::class);
        $resolver->method('get')->willReturn($layer);
        return $resolver;
    }

    public function testTheStoreViewIsADimension(): void
    {
        $this->assertSame([
            ['name' => 'perfwatch-currency', 'content' => 'GBP'],
            ['name' => 'perfwatch:dim:store', 'content' => 'uk'],
        ], $this->tags(true));
    }

    public function testTurnedOffOrEmptyAddsNoStoreTag(): void
    {
        $this->assertSame([['name' => 'perfwatch-currency', 'content' => 'GBP']], $this->tags(false));
        $this->assertSame([], $this->tags(true, 'gbp', ''));
    }

    public function testLocaleAndThemeAreDimensionsWhenTurnedOn(): void
    {
        $all = [Config::XML_DIM_LOCALE, Config::XML_DIM_THEME];
        $this->assertSame(['locale' => 'en_GB', 'theme' => 'Hyva/default'], $this->dims($all, 'cms_index_index'));
        $this->assertSame([], $this->dims([], 'cms_index_index'));
    }

    public function testProductTypeOnlyOnAProductPage(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('getTypeId')->willReturn('configurable');
        $registry = $this->createMock(Registry::class);
        $registry->method('registry')->with('current_product')->willReturn($product);
        $on = [Config::XML_DIM_PRODUCT_TYPE];
        $this->assertSame(['product_type' => 'configurable'], $this->dims($on, 'catalog_product_view', $registry));
        $this->assertSame([], $this->dims($on, 'catalog_category_view', $registry));
        $this->assertSame([], $this->dims($on, 'catalog_product_view'), 'no product in the registry');
    }

    public function testFilteredOnlyOnACategoryPage(): void
    {
        $on = [Config::XML_DIM_FILTERED];
        $this->assertSame(
            ['filtered' => 'yes'],
            $this->dims($on, 'catalog_category_view', null, $this->layerWithFilters(2))
        );
        $this->assertSame(
            ['filtered' => 'no'],
            $this->dims($on, 'catalog_category_view', null, $this->layerWithFilters(0))
        );
        $this->assertSame([], $this->dims($on, 'catalogsearch_result_index', null, $this->layerWithFilters(1)));
        $broken = $this->createMock(LayerResolver::class);
        $broken->method('get')->willThrowException(new \RuntimeException('no layer'));
        $this->assertSame([], $this->dims($on, 'catalog_category_view', null, $broken));
    }
}
