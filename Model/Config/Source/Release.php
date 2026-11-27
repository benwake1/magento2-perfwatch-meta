<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** What the snippet sends as the release each page view belongs to. */
class Release implements OptionSourceInterface
{
    public const NONE = 'none';
    public const STATIC_VERSION = 'static_version';

    /**
     * Options for the admin drop-down.
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::NONE, 'label' => __('Don\'t send a release')],
            ['value' => self::STATIC_VERSION, 'label' => __('Static content version (changes on each deploy)')],
        ];
    }
}
