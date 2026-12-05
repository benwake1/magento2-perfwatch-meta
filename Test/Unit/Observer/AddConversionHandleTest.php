<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Observer\AddConversionHandle;
use PHPUnit\Framework\TestCase;

class AddConversionHandleTest extends TestCase
{
    /**
     * Runs the observer on a page with these handles and returns the handles it added.
     *
     * @param string[] $handles
     * @param string[] $listed
     * @return string[]
     */
    private function added(array $handles, array $listed, bool $enabled = true): array
    {
        $config = $this->createMock(Config::class);
        $config->method('isConversionEnabled')->willReturn($enabled);
        $config->method('getExtraConversionHandles')->willReturn($listed);

        $added = [];
        $update = $this->createMock(ProcessorInterface::class);
        $update->method('getHandles')->willReturn($handles);
        $update->method('addHandle')->willReturnCallback(function ($handle) use (&$added, $update) {
            $added[] = $handle;
            return $update;
        });
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        $event = new Event(['layout' => $layout]);
        (new AddConversionHandle($config))->execute(new Observer(['event' => $event]));
        return $added;
    }

    public function testAListedPageGetsTheHandle(): void
    {
        $this->assertSame(
            ['perfwatch_conversion'],
            $this->added(['default', 'adyen_process_result'], ['paypal_express_success', 'adyen_process_result'])
        );
    }

    public function testAnyHandleThePageCarriesMatchesWithoutCase(): void
    {
        $this->assertSame(
            ['perfwatch_conversion'],
            $this->added(
                ['default', 'cms_page_view', 'cms_page_view_id_Order-Complete'],
                ['cms_page_view_id_order-complete']
            )
        );
    }

    public function testOtherPagesAreLeftAlone(): void
    {
        $this->assertSame([], $this->added(['default', 'cms_index_index'], ['adyen_process_result']));
        $this->assertSame([], $this->added(['default', 'adyen_process_result'], []));
        $this->assertSame([], $this->added(['default', 'adyen_process_result'], ['adyen_process_result'], false));
    }

    public function testMagentosOwnSuccessPagesAreNotTaggedTwice(): void
    {
        $this->assertSame([], $this->added(['default', 'checkout_onepage_success'], ['checkout_onepage_success']));
        $this->assertSame([], $this->added(['default', 'perfwatch_conversion', 'x_y'], ['x_y']));
    }
}
