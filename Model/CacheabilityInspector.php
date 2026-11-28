<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use Magento\Framework\View\Layout;
use Magento\Framework\View\LayoutInterface;

/**
 * Reports whether the merged page layout is full-page cacheable, using the same
 * rule Magento_PageCache uses: any <block cacheable="false"> that ends up in the
 * generated page structure makes the whole page uncacheable.
 */
class CacheabilityInspector
{
    private const XPATH = '//block[@cacheable="false"]';

    /**
     * Whether the full-page cache can store this page.
     *
     * @param LayoutInterface $layout
     * @return bool
     */
    public function isCacheable(LayoutInterface $layout): bool
    {
        return $layout->isCacheable();
    }

    /**
     * Names of the blocks that make the page uncacheable.
     *
     * @param LayoutInterface $layout
     * @return string[]
     */
    public function getNonCacheableBlocks(LayoutInterface $layout): array
    {
        $elements = [];
        if ($layout instanceof Layout) {
            $elements = $layout->getXpath(self::XPATH) ?: [];
        } else {
            $xml = $layout->getUpdate()->asSimplexml();
            $elements = $xml ? ($xml->xpath(self::XPATH) ?: []) : [];
        }

        $names = [];
        foreach ($elements as $element) {
            $name = (string)($element['name'] ?? '');
            if ($name !== '' && $layout->hasElement($name)) {
                $names[$name] = true;
            }
        }

        return array_keys($names);
    }
}
