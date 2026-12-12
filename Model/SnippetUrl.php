<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

use Laminas\Uri\Http as HttpUri;

/**
 * Pulls the rum.js URL out of what an admin pastes: the whole snippet PerfWatch
 * shows on its Install page, or just the URL. Only the URL is kept, so the
 * module renders the <script> tag itself and nothing else pasted reaches the page.
 */
class SnippetUrl
{
    /** The options rum.js reads from its URL, in the order they're kept. */
    private const OPTIONS = ['key', 'sample', 'conv', 'console', 'spa', 'endpoint'];

    /**
     * The normalised rum.js URL from a pasted snippet or URL.
     *
     * @param string $input the snippet, or just its URL
     * @return string|null null when it isn't a PerfWatch rum.js URL with a key
     */
    public function parse(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }

        // HTML: the first src that is a rum.js URL, since the design configuration's
        // head can hold other scripts too.
        if (stripos($input, '<script') !== false) {
            preg_match_all('/\ssrc\s*=\s*(["\']?)([^"\'\s>]+)\1/i', $input, $m);
            foreach ($m[2] as $src) {
                // An attribute's only escape that matters in a URL is &amp; between options.
                $url = $this->parseUrl(str_ireplace(['&amp;', '&#38;'], '&', $src));
                if ($url !== null) {
                    return $url;
                }
            }
            return null;
        }

        return $this->parseUrl($input);
    }

    /**
     * The scheme://host[:port] of a URL, for the Content Security Policy.
     *
     * @param string $url
     * @return string|null null for a relative or unparseable URL
     */
    public function origin(string $url): ?string
    {
        $uri = $this->uri($url);
        return $uri !== null ? $this->originOf($uri) : null;
    }

    /**
     * The scheme://host[:port] of a PerfWatch server the deploy token may be sent to.
     *
     * Same rule as the snippet: https, or http only for a PerfWatch on this machine,
     * so the token never crosses the network in clear text.
     *
     * @param string $url
     * @return string|null null for a relative, unparseable or plain-http URL
     */
    public function serverOrigin(string $url): ?string
    {
        $uri = $this->uri(trim($url));
        return $uri !== null && $this->isSecure($uri) ? $this->originOf($uri) : null;
    }

    /**
     * One query option of a URL, such as the site key or the beacon endpoint.
     *
     * @param string $url
     * @param string $name
     * @return string|null null when it's missing or not a single value
     */
    public function option(string $url, string $name): ?string
    {
        $value = $this->uri($url)?->getQueryAsArray()[$name] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Checks one URL and rebuilds it with only the options rum.js reads.
     *
     * @param string $input
     * @return string|null
     */
    private function parseUrl(string $input): ?string
    {
        $uri = $this->uri($input);
        if ($uri === null) {
            return null;
        }
        if (!$this->isSecure($uri)) {
            return null;
        }
        $path = (string)$uri->getPath();
        if (!preg_match('~/rum\.js$~', $path)) {
            return null;
        }

        $query = $uri->getQueryAsArray();
        if (!is_string($query['key'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/', $query['key'])) {
            return null;
        }
        $kept = [];
        foreach (self::OPTIONS as $name) {
            if (isset($query[$name]) && is_string($query[$name]) && $query[$name] !== '') {
                $kept[$name] = $query[$name];
            }
        }
        // Page views go to the endpoint, so it's held to the same rule as rum.js itself.
        if (isset($kept['endpoint'])) {
            $endpoint = $this->uri($kept['endpoint']);
            if ($endpoint === null || !$this->isSecure($endpoint)) {
                unset($kept['endpoint']);
            }
        }

        return $this->originOf($uri) . $path . '?' . http_build_query($kept, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Whether the URL is https, or http to a PerfWatch running on this machine, for testing.
     *
     * @param HttpUri $uri
     * @return bool
     */
    private function isSecure(HttpUri $uri): bool
    {
        $scheme = strtolower((string)$uri->getScheme());
        $host = strtolower((string)$uri->getHost());
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.test');
        return $scheme === 'https' || ($scheme === 'http' && $local);
    }

    /**
     * An absolute http(s) URL, parsed.
     *
     * @param string $url
     * @return HttpUri|null
     */
    private function uri(string $url): ?HttpUri
    {
        try {
            $uri = new HttpUri($url);
        } catch (\Throwable) {
            return null;
        }
        return $uri->isAbsolute() && $uri->getHost() ? $uri : null;
    }

    /**
     * Scheme, host and any port that isn't the scheme's default, lower case.
     *
     * @param HttpUri $uri
     * @return string
     */
    private function originOf(HttpUri $uri): string
    {
        $scheme = strtolower((string)$uri->getScheme());
        $port = (int)$uri->getPort();
        $default = $scheme === 'https' ? 443 : 80;
        return $scheme . '://' . strtolower((string)$uri->getHost()) . ($port && $port !== $default ? ':' . $port : '');
    }
}
