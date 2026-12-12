<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\ScopeInterface;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\RumStatus;
use PerfWatch\Meta\Model\SnippetUrl;

/**
 * "Status" under the snippet settings: whether PerfWatch is receiving page views
 * from the snippet this scope loads, asked when the page is opened.
 *
 * The check is a request to the PerfWatch server while the page renders. It's
 * capped at three seconds (see RumStatus) and only runs on this config section,
 * so a slow or unreachable server delays this one admin page, never the store.
 */
class Status extends Field
{
    /**
     * @param Context $context
     * @param RumStatus $rumStatus
     * @param SnippetUrl $snippetUrl
     * @param mixed[] $data
     */
    public function __construct(
        Context $context,
        private readonly RumStatus $rumStatus,
        private readonly SnippetUrl $snippetUrl,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * No "use default" checkbox or scope label: it's a read-out, not a setting.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        $element->unsetData(['scope', 'can_use_website_value', 'can_use_default_value']);
        return parent::render($element);
    }

    /**
     * The status line.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $url = $this->snippetUrl();
        if ($url === null) {
            return $this->line('', (string)__('No snippet for this scope yet.'));
        }
        $status = $this->rumStatus->check($url);
        $host = (string)$this->snippetUrl->origin($url);
        return match ($status['state']) {
            RumStatus::RECEIVING => $this->line('success', (string)__('Receiving page views.') . $this->lastSeen(
                $status['last_seen']
            )),
            RumStatus::WAITING => $this->line('warning', (string)__(
                'No page views in the last 24 hours. Open a storefront page, flush the cache if you just '
                . 'turned the snippet on, and check the page source for rum.js.'
            )),
            RumStatus::UNKNOWN_KEY => $this->line('error', (string)__(
                '%1 doesn\'t know this site key. Copy the snippet again from the site\'s Install page.',
                $host
            )),
            RumStatus::UNSUPPORTED => $this->line('warning', (string)__(
                '%1 can\'t report this yet: it needs a newer version of PerfWatch. Page views may '
                . 'still be arriving; the site\'s dashboard shows them.',
                $host
            )),
            default => $this->line('warning', (string)__('Couldn\'t reach %1 to check.', $host)),
        };
    }

    /**
     * " Last one at <time> UTC.", or nothing when PerfWatch didn't say.
     *
     * @param string|null $lastSeen
     * @return string
     */
    private function lastSeen(?string $lastSeen): string
    {
        return $lastSeen !== null
            ? (string)__(' Last one at %1 UTC.', str_replace(['T', 'Z'], [' ', ''], $lastSeen))
            : '';
    }

    /**
     * The rum.js URL for the scope being edited: from the HTML Head if pasted there, else this module's.
     *
     * @return string|null
     */
    private function snippetUrl(): ?string
    {
        $request = $this->getRequest();
        [$type, $code] = match (true) {
            (bool)$request->getParam('store') => [ScopeInterface::SCOPE_STORE, $request->getParam('store')],
            (bool)$request->getParam('website') => [ScopeInterface::SCOPE_WEBSITE, $request->getParam('website')],
            default => ['default', null],
        };
        $get = fn (string $path): string => (string)$this->_scopeConfig->getValue($path, $type, $code);

        $head = $get(Config::XML_DESIGN_HEAD_INCLUDES);
        if (stripos($head, '/rum.js') !== false) {
            return $this->snippetUrl->parse($head);
        }
        return $this->_scopeConfig->isSetFlag(Config::XML_SNIPPET_ENABLED, $type, $code)
            ? $this->snippetUrl->parse($get(Config::XML_SNIPPET_URL))
            : null;
    }

    /**
     * One escaped line of text, styled as an admin message of this kind.
     *
     * @param string $kind success, warning or error; empty for plain text
     * @param string $text
     * @return string
     */
    private function line(string $kind, string $text): string
    {
        $class = $kind !== '' ? ' message message-' . $kind . ' ' . $kind : '';
        return '<div class="perfwatch-status' . $class . '" role="status"><div>'
            . $this->escapeHtml($text) . '</div></div>';
    }
}
