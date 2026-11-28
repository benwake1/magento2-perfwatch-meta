<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Framework\Exception\LocalizedException;
use PerfWatch\Meta\Model\SnippetUrl;

/**
 * Accepts the snippet from PerfWatch's Install page (or just its URL) and saves
 * only the rum.js URL, so whatever else was pasted never reaches the storefront.
 */
class Snippet extends Value
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param SnippetUrl $snippetUrl
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param mixed[] $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly SnippetUrl $snippetUrl,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Keeps only the rum.js URL, or refuses the save.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        if ($value === '') {
            $this->setValue('');
            return parent::beforeSave();
        }

        $url = $this->snippetUrl->parse($value);
        if ($url === null) {
            throw new LocalizedException(__(
                'The PerfWatch snippet wasn\'t recognised. Paste the line from the site\'s Install page in '
                . 'PerfWatch, for example <script async src="https://perf.example.com/rum.js?key=..."></script>, '
                . 'or just its https URL.'
            ));
        }
        $this->setValue($url);
        return parent::beforeSave();
    }
}
