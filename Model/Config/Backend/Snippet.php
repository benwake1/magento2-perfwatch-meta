<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use PerfWatch\Meta\Model\SnippetUrl;

/**
 * Accepts the snippet from PerfWatch's Install page (or just its URL) and saves
 * only the rum.js URL, so whatever else was pasted never reaches the storefront.
 */
class Snippet extends Value
{
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        if ($value === '') {
            $this->setValue('');
            return parent::beforeSave();
        }

        $url = SnippetUrl::parse($value);
        if ($url === null) {
            throw new LocalizedException(__(
                'The PerfWatch snippet wasn\'t recognised. Paste the line from the site\'s Install page in PerfWatch, '
                . 'for example <script async src="https://perf.example.com/rum.js?key=..."></script>, or just its https URL.'
            ));
        }
        $this->setValue($url);
        return parent::beforeSave();
    }
}
