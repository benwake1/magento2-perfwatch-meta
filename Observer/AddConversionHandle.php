<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;
use PerfWatch\Meta\Model\Config;

/**
 * Adds the `perfwatch_conversion` layout handle to the pages listed in
 * Conversion Tag > Other Success Pages, such as a payment provider's own success page.
 *
 * That handle adds the conversion tag, whose block is cacheable="false": a listed
 * page is never stored in the full-page cache, so only list pages that are
 * already uncacheable (success pages are).
 */
class AddConversionHandle implements ObserverInterface
{
    public const HANDLE = 'perfwatch_conversion';

    /**
     * Handles that already carry the conversion tag from their own layout file.
     */
    private const BUILT_IN = ['checkout_onepage_success', 'multishipping_checkout_success'];

    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Adds the handle when the page carries one of the listed handles.
     *
     * A listed handle may be the page's full action name or any other handle it has,
     * compared without case: the list is stored in lower case, CMS identifiers are not.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $layout = $observer->getEvent()->getData('layout');
        if (!$layout instanceof LayoutInterface || !$this->config->isConversionEnabled()) {
            return;
        }
        $listed = $this->config->getExtraConversionHandles();
        if ($listed === []) {
            return;
        }
        $update = $layout->getUpdate();
        $handles = array_map('strtolower', $update->getHandles());
        if (array_intersect($handles, self::BUILT_IN) !== [] || in_array(self::HANDLE, $handles, true)) {
            return;
        }
        if (array_intersect($handles, $listed) !== []) {
            $update->addHandle(self::HANDLE);
        }
    }
}
