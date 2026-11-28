<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use Magento\Framework\App\Request\Http as HttpRequest;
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
        $meta = new PageMeta(
            $this->createMock(HttpRequest::class),
            $config,
            new PageTypeResolver(),
            $this->createMock(CacheabilityInspector::class),
            $storeManager
        );
        return $meta->getTags($this->createMock(LayoutInterface::class));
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
}
