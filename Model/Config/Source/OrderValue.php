<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** Which order total is sent as the conversion value. Values are sales_order columns. */
class OrderValue implements OptionSourceInterface
{
    public const NONE = 'none';
    public const BASE_GRAND_TOTAL = 'base_grand_total';
    public const GRAND_TOTAL = 'grand_total';
    public const BASE_SUBTOTAL = 'base_subtotal';

    /**
     * Options for the admin drop-down.
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::BASE_GRAND_TOTAL, 'label' => __('Grand total, base currency')],
            ['value' => self::BASE_SUBTOTAL, 'label' => __('Subtotal, base currency (no shipping)')],
            ['value' => self::GRAND_TOTAL, 'label' => __('Grand total, currency the customer paid in')],
            ['value' => self::NONE, 'label' => __('Don\'t send a value')],
        ];
    }
}
