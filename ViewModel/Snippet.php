<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\View\Deployment\Version;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Config\Source\Release;

/**
 * Builds the <script> tag that loads PerfWatch's rum.js. Only store config and
 * the deployed static version go into it, so it is the same for every visitor
 * and safe to store in the full-page cache. The host it is served on is part of
 * every full-page cache key (built-in and Varnish), so leaving the tag out on hosts
 * that aren't live is cache-safe too.
 */
class Snippet implements ArgumentInterface
{
    /**
     * @param Config $config
     * @param Version $staticVersion
     * @param Http $request
     */
    public function __construct(
        private readonly Config $config,
        private readonly Version $staticVersion,
        private readonly Http $request
    ) {
    }

    /**
     * The rum.js <script> tag's attributes.
     *
     * @return array<string, string>|null attributes for the <script>, or null for no tag
     */
    public function getAttributes(): ?array
    {
        if (!$this->config->isSnippetEnabled() || $this->config->isSnippetInDesignHead()) {
            return null;
        }
        // A staging or development copy of the live database: send nothing from it.
        if (!$this->config->isLiveHost((string)$this->request->getHttpHost())) {
            return null;
        }
        $url = $this->config->getSnippetUrl();
        if ($url === null) {
            return null;
        }

        $attributes = ['src' => $url];
        if ($this->config->getSnippetRelease() === Release::STATIC_VERSION) {
            try {
                $version = (string)$this->staticVersion->getValue();
            } catch (\Throwable) {
                $version = '';
            }
            if ($version !== '') {
                $attributes['data-release'] = mb_substr($version, 0, 100);
            }
        }
        return $attributes;
    }
}
