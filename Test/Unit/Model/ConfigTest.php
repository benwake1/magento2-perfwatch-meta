<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Config\Source\ListBlocks;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private const URL = 'https://perf.example.com/rum.js?key=abcdefghij0123456789';

    /** @param array<string, mixed> $values */
    private function config(array $values, string $mode = State::MODE_PRODUCTION): Config
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);
        $scope->method('isSetFlag')->willReturnCallback(fn (string $path) => !empty($values[$path]));
        $state = $this->createMock(State::class);
        $state->method('getMode')->willReturn($mode);
        return new Config($scope, $state, new SnippetUrl());
    }

    public function testTheDeployTokenComesBackAlreadyDecrypted(): void
    {
        $this->assertSame('plain', $this->config([Config::XML_RELEASE_TOKEN => 'plain'])->getDeployToken());
        // Magento decrypts it on read only because config.xml names the backend model.
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/config.xml');
        $this->assertSame(
            'Magento\Config\Model\Config\Backend\Encrypted',
            (string)$xml->default->perfwatch_meta->release->token['backend_model']
        );
    }

    public function testTheModuleSnippetLoadsWhenOn(): void
    {
        $config = $this->config([Config::XML_SNIPPET_ENABLED => 1, Config::XML_SNIPPET_URL => self::URL]);
        $this->assertSame(self::URL, $config->getSnippetUrl());
        $this->assertSame(self::URL, $config->getLoadedSnippetUrl());
        $this->assertFalse($config->isSnippetInDesignHead());

        $this->assertNull($this->config([Config::XML_SNIPPET_URL => self::URL])->getLoadedSnippetUrl());
    }

    public function testASnippetInTheDesignHeadWinsSoNothingIsLoadedTwice(): void
    {
        $other = 'https://perf.example.com/rum.js?key=zyxwvutsrq9876543210';
        $config = $this->config([
            Config::XML_SNIPPET_ENABLED => 1,
            Config::XML_SNIPPET_URL => self::URL,
            Config::XML_DESIGN_HEAD_INCLUDES => '<link rel="stylesheet" href="/x.css">'
                . '<script async src="' . $other . '"></script>',
        ]);
        $this->assertTrue($config->isSnippetInDesignHead());
        $this->assertSame($other, $config->getLoadedSnippetUrl());
    }

    public function testABadUrlSetFromTheCommandLineIsIgnored(): void
    {
        $config = $this->config([
            Config::XML_SNIPPET_ENABLED => 1,
            Config::XML_SNIPPET_URL => 'http://evil.example/x.js',
        ]);
        $this->assertNull($config->getLoadedSnippetUrl());
    }

    public function testOtherSuccessPagesKeepHandlesWithHyphensAndDropJunk(): void
    {
        $config = $this->config([Config::XML_CONVERSION_HANDLES =>
            "Paypal_Express_Success\r\ncms_page_view_id_order-complete, x<y\n\npaypal_express_success"]);
        $this->assertSame(
            ['paypal_express_success', 'cms_page_view_id_order-complete'],
            $config->getExtraConversionHandles()
        );
    }

    public function testListingBlocksDefaultsToDeveloperModeOnly(): void
    {
        $values = [Config::XML_CACHEABLE_LIST_BLOCKS => ListBlocks::DEVELOPER_ONLY];
        $this->assertFalse($this->config($values)->shouldListBlocks());
        $this->assertTrue($this->config($values, State::MODE_DEVELOPER)->shouldListBlocks());
    }

    public function testConversionNameKeepsOnlyWhatPerfWatchKeeps(): void
    {
        $config = $this->config([Config::XML_CONVERSION_NAME => ' order: placed! ']);
        $this->assertSame('order: placed', $config->getConversionName());
        $this->assertSame('order', $this->config([Config::XML_CONVERSION_NAME => '<>'])->getConversionName());
    }

    public function testReleasesGoToTheServerSetOrTheSnippetsServer(): void
    {
        // A snippet in the HTML Head is editable with design access alone, so the token never follows it.
        $this->assertNull($this->config([
            Config::XML_DESIGN_HEAD_INCLUDES => '<script async src="' . self::URL . '"></script>',
        ])->getReleaseServer());
        $config = $this->config([Config::XML_SNIPPET_URL => self::URL]);
        $this->assertSame('https://perf.example.com', $config->getReleaseServer());
        $this->assertSame('https://other.example.com:8443', $this->config([
            Config::XML_SNIPPET_URL => self::URL,
            Config::XML_RELEASE_SERVER => 'https://Other.example.com:8443/some/path',
        ])->getReleaseServer());
        $this->assertNull($this->config([])->getReleaseServer());
        // Set over plain http with config:set: refused rather than sending the token in clear text.
        $this->assertNull($this->config([
            Config::XML_SNIPPET_URL => self::URL,
            Config::XML_RELEASE_SERVER => 'http://perf.example.com',
        ])->getReleaseServer());
    }

    public function testLiveHosts(): void
    {
        $this->assertTrue($this->config([])->isLiveHost('staging.example.com'));

        $config = $this->config([
            Config::XML_SNIPPET_LIVE_HOSTS
                => "https://Shop.Example.com/\n*.preview.example.com\r\n\nwww.example.com:443",
        ]);
        $this->assertSame(['shop.example.com', '*.preview.example.com', 'www.example.com'], $config->getLiveHosts());
        $this->assertTrue($config->isLiveHost('shop.example.com'));
        $this->assertTrue($config->isLiveHost('SHOP.example.com.'));
        $this->assertTrue($config->isLiveHost('www.example.com'));
        $this->assertTrue($config->isLiveHost('pr-12.preview.example.com'));
        $this->assertFalse($config->isLiveHost('preview.example.com'), 'a wildcard covers subdomains only');
        $this->assertFalse($config->isLiveHost('evilpreview.example.com'));
        $this->assertFalse($config->isLiveHost('staging.example.com'));
        $this->assertFalse($config->isLiveHost('shop.example.com.staging.test'));
    }
}
