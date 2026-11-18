<?php
declare(strict_types=1);

namespace BenWake\PerfWatchMeta\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ListBlocks implements OptionSourceInterface
{
    public const NO = 0;
    public const YES = 1;
    public const DEVELOPER_ONLY = 2;

    public function toOptionArray(): array
    {
        return [
            ['value' => self::DEVELOPER_ONLY, 'label' => __('Developer mode only')],
            ['value' => self::YES, 'label' => __('Yes (all modes)')],
            ['value' => self::NO, 'label' => __('No')],
        ];
    }
}
