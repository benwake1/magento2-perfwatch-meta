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
     * @param bool $withValue false where there's no single order (multishipping)
     * @return array<string, string>|null attributes for the <meta>, or null for no tag
     */
    public function getTag(bool $withValue = true): ?array
    {
        if (!$this->config->isConversionEnabled()) {
            return null;
        }

        $tag = ['name' => 'perfwatch-conversion', 'content' => $this->config->getConversionName()];

        $field = $this->config->getConversionValueField();
        if ($withValue && $field !== OrderValue::NONE) {
            $order = $this->checkoutSession->getLastRealOrder();
            if ($order->getId()) {
                $value = $order->getData($field);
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
            }
        }

        return $tag;
    }
}
