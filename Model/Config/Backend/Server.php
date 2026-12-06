<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use PerfWatch\Meta\Model\SnippetUrl;

/**
 * Releases > PerfWatch Server: saves only scheme://host[:port], and only an https
 * one, since bin/magento perfwatch:release sends the deploy token to it.
 */
class Server extends Value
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
     * Keeps only the server's origin, or refuses the save.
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

        $origin = $this->snippetUrl->serverOrigin($value);
        if ($origin === null) {
            throw new LocalizedException(__(
                'The PerfWatch Server must be an https URL, such as https://perf.example.com, '
                . 'because the deploy token is sent to it.'
            ));
        }
        $this->setValue($origin);
        return parent::beforeSave();
    }
}
