<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use Magento\Framework\HTTP\ClientInterface;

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

    /**
     * @param ClientInterface $client
     */
    public function __construct(private readonly ClientInterface $client)
    {
    }

    /**
     * The status for a rum.js URL.
     *
     * @param string $snippetUrl a URL SnippetUrl::parse() accepted
     * @return array{state: string, last_seen: string|null}
     */
    public function check(string $snippetUrl): array
    {
        $origin = SnippetUrl::origin($snippetUrl);
        $query = (string)parse_url($snippetUrl, PHP_URL_QUERY);
        parse_str($query, $params);
        $key = $params['key'] ?? null;
        if ($origin === null || !is_string($key) || $key === '') {
            return ['state' => self::UNKNOWN_KEY, 'last_seen' => null];
        }

        try {
            // The admin page waits for this, so give up quickly.
            $this->client->setTimeout(3);
            $this->client->addHeader('Accept', 'application/json');
            $this->client->get($origin . '/api/rum-status?key=' . rawurlencode($key));
        } catch (\Exception) {
            return ['state' => self::UNREACHABLE, 'last_seen' => null];
        }

        $status = $this->client->getStatus();
        if ($status === 404) {
            return ['state' => self::UNKNOWN_KEY, 'last_seen' => null];
        }
        $body = json_decode((string)$this->client->getBody(), true);
        if ($status !== 200 || !is_array($body) || !isset($body['receiving'])) {
            return ['state' => self::UNREACHABLE, 'last_seen' => null];
        }
        $last = is_string($body['last_seen'] ?? null) ? $body['last_seen'] : null;
        return ['state' => $body['receiving'] ? self::RECEIVING : self::WAITING, 'last_seen' => $last];
    }
}
