<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use Magento\Framework\HTTP\ClientFactory;

/**
 * Asks PerfWatch whether page views are arriving for a snippet's site key
 * (GET /api/rum-status), for the line under the Snippet setting in the admin.
 * PerfWatch only answers yes or no and when the last one came in.
 */
class RumStatus
{
    public const RECEIVING = 'receiving';
    public const WAITING = 'waiting';
    public const UNKNOWN_KEY = 'unknown_key';
    public const UNREACHABLE = 'unreachable';
    /** A PerfWatch server from before the status check was added. */
    public const UNSUPPORTED = 'unsupported';

    /**
     * @param ClientFactory $clientFactory a new client per check, so its headers and timeout reach no other code
     * @param SnippetUrl $snippetUrl
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly SnippetUrl $snippetUrl
    ) {
    }

    /**
     * The status for a rum.js URL.
     *
     * @param string $snippetUrl a URL SnippetUrl accepted
     * @return array{state: string, last_seen: string|null}
     */
    public function check(string $snippetUrl): array
    {
        $origin = $this->snippetUrl->origin($snippetUrl);
        $key = $this->snippetUrl->option($snippetUrl, 'key');
        if ($origin === null || $key === null) {
            return ['state' => self::UNKNOWN_KEY, 'last_seen' => null];
        }

        $client = $this->clientFactory->create();
        try {
            // The admin page waits for this, so give up quickly.
            $client->setTimeout(3);
            $client->addHeader('Accept', 'application/json');
            $client->get($origin . '/api/rum-status?key=' . rawurlencode($key));
        } catch (\Exception) {
            return ['state' => self::UNREACHABLE, 'last_seen' => null];
        }

        $status = $client->getStatus();
        $body = json_decode((string)$client->getBody(), true);
        if ($status === 404) {
            // PerfWatch says {"site":false} for a key it doesn't know; any other 404 is a server without the check.
            $known = is_array($body) && ($body['site'] ?? null) === false;
            return ['state' => $known ? self::UNKNOWN_KEY : self::UNSUPPORTED, 'last_seen' => null];
        }
        if ($status !== 200 || !is_array($body) || !isset($body['receiving'])) {
            return ['state' => self::UNREACHABLE, 'last_seen' => null];
        }
        $last = is_string($body['last_seen'] ?? null) ? $body['last_seen'] : null;
        return ['state' => $body['receiving'] ? self::RECEIVING : self::WAITING, 'last_seen' => $last];
    }
}
