<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model\Csp;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\SnippetUrl;

/**
 * Lets the PerfWatch server through Magento's Content Security Policy: rum.js
 * is loaded from it (script-src) and sends its beacon to it (connect-src).
 * Magento 2.4.7+ enforces the policy on checkout, so without this rum.js is
 * blocked there; elsewhere it would fill the CSP report with violations.
 * Works for the module's snippet and for one pasted into the design configuration.
 */
class SnippetPolicyCollector implements PolicyCollectorInterface
{
    public function __construct(private readonly Config $config)
    {
    }

    public function collect(array $defaultPolicies = []): array
    {
        $policies = $defaultPolicies;
        if (!$this->config->isCspWhitelistEnabled()) {
            return $policies;
        }
        $url = $this->config->getLoadedSnippetUrl();
        $origin = $url ? SnippetUrl::origin($url) : null;
        if ($origin === null) {
            return $policies;
        }

        $policies[] = new FetchPolicy('script-src', false, [$origin]);

        $connect = [$origin];
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $endpoint = is_string($query['endpoint'] ?? null) ? SnippetUrl::origin($query['endpoint']) : null;
        if ($endpoint !== null && $endpoint !== $origin) {
            $connect[] = $endpoint;
        }
        $policies[] = new FetchPolicy('connect-src', false, $connect);

        return $policies;
    }
}
