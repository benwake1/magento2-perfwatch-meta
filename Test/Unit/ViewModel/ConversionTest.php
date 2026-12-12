<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\DataObject;
use Magento\Framework\Session\Generic as GenericSession;
use Magento\Sales\Model\Order;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Config\Source\OrderValue;
use PerfWatch\Meta\ViewModel\Conversion;
use PHPUnit\Framework\TestCase;

class ConversionTest extends TestCase
{
    /** @var DataObject what the checkout session holds, kept between page views */
    private DataObject $stored;

    /** @var array<int, string> the orders multishipping checkout last placed (entity ID => increment ID) */
    private array $multishippingOrders = [];

    protected function setUp(): void
    {
        $this->stored = new DataObject();
    }

    /**
     * The view model with this order as the session's last one.
     *
     * @param string|null $incrementId null for no order in the session
     * @param string $field the Order Value setting
     * @return Conversion
     */
    private function conversion(?string $incrementId, string $field = OrderValue::BASE_GRAND_TOTAL): Conversion
    {
        $config = $this->createMock(Config::class);
        $config->method('isConversionEnabled')->willReturn(true);
        $config->method('getConversionName')->willReturn('order');
        $config->method('getConversionValueField')->willReturn($field);

        $order = $this->createMock(Order::class);
        $order->method('getId')->willReturn($incrementId !== null ? 42 : null);
        $order->method('getIncrementId')->willReturn($incrementId);
        $order->method('getData')->willReturnMap([['base_grand_total', null, '123.4']]);
        $order->method('getBaseCurrencyCode')->willReturn('GBP');

        $session = $this->createMock(GenericSession::class);
        $session->method('getData')->willReturnCallback(
            fn (string $key) => $key === 'order_ids' && $this->multishippingOrders ? $this->multishippingOrders : null
        );

        return new Conversion($config, $this->session($order), $session);
    }

    /**
     * A checkout session over $this->stored. The real one passes setData to its storage
     * through SessionManager::__call, which a mock can't stand in for.
     *
     * @param Order $order
     * @return CheckoutSession
     */
    private function session(Order $order): CheckoutSession
    {
        return new class ($order, $this->stored) extends CheckoutSession {
            /**
             * @param Order $order
             * @param DataObject $data
             */
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock
            public function __construct(private readonly Order $order, private readonly DataObject $data)
            {
            }

            /** @inheritdoc */
            public function getLastRealOrder()
            {
                return $this->order;
            }

            /** @inheritdoc */
            public function getData($key = '', $clear = false)
            {
                return $this->data->getData($key);
            }

            /**
             * @param string $key
             * @param mixed $value
             * @return $this
             */
            public function setData(string $key, mixed $value): self
            {
                $this->data->setData($key, $value);
                return $this;
            }
        };
    }

    public function testTheOrderIsReportedWithItsValueOnce(): void
    {
        $expected = [
            'name' => 'perfwatch-conversion',
            'content' => 'order',
            'data-value' => '123.40',
            'data-currency' => 'GBP',
        ];
        $this->assertSame($expected, $this->conversion('000000101')->getTag());
        // A refresh, the back button, or Magento's success page after a payment module's own.
        $this->assertNull($this->conversion('000000101')->getTag());
        $this->assertNull($this->conversion('000000101')->getTag(true, true));
        // The next order counts again.
        $this->assertSame($expected, $this->conversion('000000102')->getTag(true, true));
    }

    public function testOnceEvenWithoutAValue(): void
    {
        $tag = ['name' => 'perfwatch-conversion', 'content' => 'order'];
        $this->assertSame($tag, $this->conversion('000000101', OrderValue::NONE)->getTag());
        $this->assertNull($this->conversion('000000101', OrderValue::NONE)->getTag());
    }

    public function testOtherSuccessPagesNeedAnOrder(): void
    {
        $this->assertNull($this->conversion(null)->getTag(true, true));
        // Magento's own success page checks for the order itself.
        $this->assertSame(
            ['name' => 'perfwatch-conversion', 'content' => 'order'],
            $this->conversion(null)->getTag()
        );
    }

    public function testMultishippingHasNoSingleOrder(): void
    {
        $tag = ['name' => 'perfwatch-conversion', 'content' => 'order'];
        $this->multishippingOrders = [7 => '000000101', 8 => '000000102'];
        $this->assertSame($tag, $this->conversion('000000100')->getTag(false));
        // The success page shown again (a refresh or the back button) doesn't count the orders twice.
        $this->assertNull($this->conversion('000000100')->getTag(false));
        // The next multishipping checkout counts again.
        $this->multishippingOrders = [9 => '000000103'];
        $this->assertSame($tag, $this->conversion('000000100')->getTag(false));
        // A single order's page is keyed on its own order, so it still counts.
        $this->assertArrayHasKey('data-value', (array)$this->conversion('000000100')->getTag());
    }

    public function testMultishippingWithoutOrdersInTheSessionStillCounts(): void
    {
        $tag = ['name' => 'perfwatch-conversion', 'content' => 'order'];
        $first = $this->conversion(null)->getTag(false);
        $refreshed = $this->conversion(null)->getTag(false);
        $this->assertSame([$tag, $tag], [$first, $refreshed], 'nothing to key on, so every view counts');
    }
}
