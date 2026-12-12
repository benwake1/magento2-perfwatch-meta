<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Choices for List Non-cacheable Blocks: when block names go into the page-cacheable tag.
 */
class ListBlocks implements OptionSourceInterface
{
    public const NO = 0;
    public const YES = 1;
    public const DEVELOPER_ONLY = 2;

    /**
     * Options for the admin drop-down.
     *
     * @return array<int, array{value: int, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::DEVELOPER_ONLY, 'label' => __('Developer mode only')],
            ['value' => self::YES, 'label' => __('Yes (all modes)')],
            ['value' => self::NO, 'label' => __('No')],
        ];
    }
}
