<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model;

use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SnippetUrlTest extends TestCase
{
    private const KEY = 'abcdefghij0123456789';

    /** @return array<string, array{string, string}> */
    public static function accepted(): array
    {
        $url = 'https://perf.example.com/rum.js?key=' . self::KEY;
        return [
            'the snippet' => ['<script async src="' . $url . '"></script>', $url],
            'just the URL' => [$url, $url],
            'escaped ampersands' => ['<script src="' . $url . '&amp;conv=1"></script>', $url . '&conv=1'],
            'single quotes and a port' => [
                "<script async src='https://perf.example.com:8443/rum.js?key=" . self::KEY . "'></script>",
                'https://perf.example.com:8443/rum.js?key=' . self::KEY,
            ],
            'other scripts first' => [
                '<script src="https://cdn.example/a.js"></script>' . "\n" . '<script src="' . $url . '"></script>',
                $url,
            ],
            'unknown options dropped, known ones ordered' => [
                $url . '&evil=1&spa=1&sample=0.5',
                $url . '&sample=0.5&spa=1',
            ],
            'http on a .test host' => [
                'http://perfwatch.test/rum.js?key=' . self::KEY,
                'http://perfwatch.test/rum.js?key=' . self::KEY,
            ],
            'http on IPv6 localhost' => [
                'http://[::1]:8080/rum.js?key=' . self::KEY,
                'http://[::1]:8080/rum.js?key=' . self::KEY,
            ],
            'the default port dropped' => ['https://perf.example.com:443/rum.js?key=' . self::KEY, $url],
            'upper-case host' => ['https://PERF.example.com/rum.js?key=' . self::KEY, $url],
        ];
    }

    #[DataProvider('accepted')]
    public function testAccepts(string $input, string $expected): void
    {
        $this->assertSame($expected, (new SnippetUrl())->parse($input));
    }

    /** @return array<string, array{string}> */
    public static function rejected(): array
    {
        return [
            'empty' => [''],
            'plain http' => ['http://perf.example.com/rum.js?key=' . self::KEY],
            'another script' => ['https://perf.example.com/other.js?key=' . self::KEY],
            'no key' => ['https://perf.example.com/rum.js'],
            'a key with markup' => ['https://perf.example.com/rum.js?key=bad"><script>'],
            'javascript URL' => ['javascript:alert(1)//rum.js?key=' . self::KEY],
            'protocol-relative' => ['<script src="//perf.example.com/rum.js?key=' . self::KEY . '"></script>'],
            'inline script' => ['<script>alert(1)</script>'],
        ];
    }

    #[DataProvider('rejected')]
    public function testRejects(string $input): void
    {
        $this->assertNull((new SnippetUrl())->parse($input));
    }

    public function testOrigin(): void
    {
        $snippetUrl = new SnippetUrl();
        $this->assertSame('https://perf.example.com', $snippetUrl->origin('https://perf.example.com/rum.js?key=x'));
        $this->assertSame('https://perf.example.com:8443', $snippetUrl->origin('https://Perf.example.com:8443/x'));
        $this->assertNull($snippetUrl->origin('/relative'));
    }

    public function testTheDeployTokenOnlyGoesOverHttps(): void
    {
        $snippetUrl = new SnippetUrl();
        $this->assertSame('https://perf.example.com', $snippetUrl->serverOrigin(' https://perf.example.com/x '));
        $this->assertSame('http://perf.test:8000', $snippetUrl->serverOrigin('http://perf.test:8000'));
        $this->assertSame('http://localhost', $snippetUrl->serverOrigin('http://localhost/'));
        $this->assertNull($snippetUrl->serverOrigin('http://perf.example.com'));
        $this->assertNull($snippetUrl->serverOrigin('ftp://perf.example.com'));
        $this->assertNull($snippetUrl->serverOrigin('perf.example.com'));
    }

    public function testOption(): void
    {
        $url = 'https://perf.example.com/rum.js?key=' . self::KEY . '&endpoint=' . rawurlencode('https://b.example/x');
        $this->assertSame(self::KEY, (new SnippetUrl())->option($url, 'key'));
        $this->assertSame('https://b.example/x', (new SnippetUrl())->option($url, 'endpoint'));
        $this->assertNull((new SnippetUrl())->option($url, 'sample'));
        $this->assertNull((new SnippetUrl())->option('https://perf.example.com/rum.js?key[]=x', 'key'));
    }

    public function testTheEndpointIsKeptOnlyOverHttps(): void
    {
        $base = 'https://perf.example.com/rum.js?key=' . self::KEY . '&endpoint=';
        $snippetUrl = new SnippetUrl();
        $this->assertSame(
            $base . rawurlencode('https://b.example/x'),
            $snippetUrl->parse($base . rawurlencode('https://b.example/x'))
        );
        $this->assertSame(
            $base . rawurlencode('http://perf.test/x'),
            $snippetUrl->parse($base . rawurlencode('http://perf.test/x'))
        );
        $plain = 'https://perf.example.com/rum.js?key=' . self::KEY;
        $this->assertSame($plain, $snippetUrl->parse($base . rawurlencode('http://b.example/x')));
        $this->assertSame($plain, $snippetUrl->parse($base . rawurlencode('javascript:alert(1)')));
        $this->assertSame($plain, $snippetUrl->parse($base . '/beacon'));
    }
}
