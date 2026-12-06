<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use Magento\Checkout\Model\Session as CheckoutSession;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Config\Source\OrderValue;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Builds <meta name="perfwatch-conversion"> for the order success page.
 *
 * Unlike PageMeta this reads the checkout session (the order just placed), so
 * it must only run on pages that never go into the full-page cache. Magento's
 * success pages are already uncacheable, and the block that uses this is also
 * marked cacheable="false" so an order total can never end up in a cached page.
 */
class Conversion implements ArgumentInterface
{
    /**
     * Checkout session key holding the increment ID of the order last reported.
     */
    private const REPORTED_KEY = 'perfwatch_reported_order';

    /**
     * @param Config $config
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(
        private readonly Config $config,
        private readonly CheckoutSession $checkoutSession
    ) {
    }

    /**
     * The conversion tag's attributes for the order just placed.
     *
     * Each order is reported once per session: a page that shows it again (a
     * refresh, the back button, a payment module's success page followed by
     * Magento's own) gets no tag, so it is never counted twice.
     *
     * @param bool $withValue false where there's no single order (multishipping)
     * @param bool $requireOrder true for Other Success Pages: no order in the session, no tag
     * @return array<string, string>|null attributes for the <meta>, or null for no tag
     */
    public function getTag(bool $withValue = true, bool $requireOrder = false): ?array
    {
        if (!$this->config->isConversionEnabled()) {
            return null;
        }

        $tag = ['name' => 'perfwatch-conversion', 'content' => $this->config->getConversionName()];
        if (!$withValue) {
            return $tag;
        }

        $order = $this->checkoutSession->getLastRealOrder();
        $orderId = $order->getId() ? (string)$order->getIncrementId() : '';
        if ($orderId === '') {
            return $requireOrder ? null : $tag;
        }
        if ($this->checkoutSession->getData(self::REPORTED_KEY) === $orderId) {
            return null;
        }
        $this->checkoutSession->setData(self::REPORTED_KEY, $orderId);

        $field = $this->config->getConversionValueField();
        $value = $field !== OrderValue::NONE ? $order->getData($field) : null;
        if (is_numeric($value)) {
            $tag['data-value'] = number_format((float)$value, 2, '.', '');
            // base_* totals are in the base currency, grand_total in the one the customer paid in.
            $currency = $field === OrderValue::GRAND_TOTAL
                ? $order->getOrderCurrencyCode()
                : $order->getBaseCurrencyCode();
            if (is_string($currency) && preg_match('/^[A-Z]{3}$/', $currency)) {
                $tag['data-currency'] = $currency;
            }
        }

        return $tag;
    }
}
