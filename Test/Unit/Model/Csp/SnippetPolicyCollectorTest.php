<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model\Csp;

use Magento\Csp\Model\Policy\FetchPolicy;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Csp\SnippetPolicyCollector;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\TestCase;

class SnippetPolicyCollectorTest extends TestCase
{
    private function collector(?string $url, bool $enabled = true): SnippetPolicyCollector
    {
        $config = $this->createMock(Config::class);
        $config->method('isCspWhitelistEnabled')->willReturn($enabled);
        $config->method('getLoadedSnippetUrl')->willReturn($url);
        return new SnippetPolicyCollector($config, new SnippetUrl());
    }

    /**
     * Hosts in each policy.
     *
     * @param array<int, mixed> $policies
     * @return array<string, string[]> policy id => hosts
     */
    private function hosts(array $policies): array
    {
        $out = [];
        foreach ($policies as $policy) {
            $this->assertInstanceOf(FetchPolicy::class, $policy);
            $this->assertFalse($policy->isNoneAllowed());
            $out[$policy->getId()] = $policy->getHostSources();
        }
        return $out;
    }

    public function testAllowsTheServerForTheScriptAndTheBeacon(): void
    {
        $policies = $this->collector('https://perf.example.com/rum.js?key=abcdefghij0123456789')->collect();
        $this->assertSame(
            ['script-src' => ['https://perf.example.com'], 'connect-src' => ['https://perf.example.com']],
            $this->hosts($policies)
        );
    }

    public function testASeparateBeaconEndpointIsAllowedToo(): void
    {
        $url = 'https://perf.example.com/rum.js?key=abcdefghij0123456789&endpoint='
            . rawurlencode('https://beacon.example.com/api/beacon');
        $this->assertSame(
            ['https://perf.example.com', 'https://beacon.example.com'],
            $this->hosts($this->collector($url)->collect())['connect-src']
        );
    }

    public function testKeepsTheOtherCollectorsPolicies(): void
    {
        $existing = new FetchPolicy('img-src', false, ['https://img.example']);
        $policies = $this->collector('https://perf.example.com/rum.js?key=abcdefghij0123456789')->collect([$existing]);
        $this->assertSame($existing, $policies[0]);
        $this->assertCount(3, $policies);
    }

    public function testAddsNothingWhenOffOrWithoutASnippet(): void
    {
        $url = 'https://perf.example.com/rum.js?key=abcdefghij0123456789';
        $this->assertSame([], $this->collector($url, false)->collect());
        $this->assertSame([], $this->collector(null)->collect());
    }
}
