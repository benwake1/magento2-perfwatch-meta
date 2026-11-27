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
            'other scripts first' => ['<script src="https://cdn.example/a.js"></script>' . "\n" . '<script src="' . $url . '"></script>', $url],
            'unknown options dropped, known ones ordered' => [$url . '&evil=1&spa=1&sample=0.5', $url . '&sample=0.5&spa=1'],
            'http on a .test host' => ['http://perfwatch.test/rum.js?key=' . self::KEY, 'http://perfwatch.test/rum.js?key=' . self::KEY],
            'upper-case host' => ['https://PERF.example.com/rum.js?key=' . self::KEY, $url],
        ];
    }

    #[DataProvider('accepted')]
    public function testAccepts(string $input, string $expected): void
    {
        $this->assertSame($expected, SnippetUrl::parse($input));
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
        $this->assertNull(SnippetUrl::parse($input));
    }

    public function testOrigin(): void
    {
        $this->assertSame('https://perf.example.com', SnippetUrl::origin('https://perf.example.com/rum.js?key=x'));
        $this->assertSame('https://perf.example.com:8443', SnippetUrl::origin('https://Perf.example.com:8443/x'));
        $this->assertNull(SnippetUrl::origin('/relative'));
    }
}
