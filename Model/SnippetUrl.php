<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

/**
 * Pulls the rum.js URL out of what an admin pastes: the whole snippet PerfWatch
 * shows on its Install page, or just the URL. Only the URL is kept, so the
 * module renders the <script> tag itself and nothing else pasted reaches the page.
 */
class SnippetUrl
{
    /**
     * @return string|null the normalised URL, or null when it isn't a PerfWatch rum.js URL with a key
     */
    public static function parse(string $input): ?string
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
                $url = self::parseUrl(html_entity_decode($src, ENT_QUOTES | ENT_HTML5));
                if ($url !== null) {
                    return $url;
                }
            }
            return null;
        }

        return self::parseUrl($input);
    }

    private static function parseUrl(string $input): ?string
    {
        $parts = parse_url($input);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        // http only for a PerfWatch running on this machine, for testing.
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.test');
        if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
            return null;
        }
        if (!preg_match('~/rum\.js$~', $parts['path'] ?? '')) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        if (!is_string($query['key'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{8,64}$/', $query['key'])) {
            return null;
        }
        // Keep only the options rum.js reads from its URL, in a stable order.
        $kept = [];
        foreach (['key', 'sample', 'conv', 'console', 'spa', 'endpoint'] as $name) {
            if (isset($query[$name]) && is_string($query[$name]) && $query[$name] !== '') {
                $kept[$name] = $query[$name];
            }
        }

        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        return $scheme . '://' . $host . $port . $parts['path'] . '?' . http_build_query($kept, '', '&', PHP_QUERY_RFC3986);
    }

    /** scheme://host[:port] of a URL, for the Content Security Policy. */
    public static function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . $port;
    }
}
