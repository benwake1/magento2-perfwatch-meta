<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\View\Deployment\Version;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\Config\Source\Release;
use PerfWatch\Meta\ViewModel\Snippet;
use PHPUnit\Framework\TestCase;

class SnippetTest extends TestCase
{
    private const URL = 'https://perf.example.com/rum.js?key=abcdefghij0123456789';

    private function viewModel(
        bool $enabled,
        bool $inHead = false,
        string $release = Release::NONE,
        bool $live = true
    ): Snippet {
        $config = $this->createMock(Config::class);
        $config->method('isSnippetEnabled')->willReturn($enabled);
        $config->method('isSnippetInDesignHead')->willReturn($inHead);
        $config->method('getSnippetUrl')->willReturn(self::URL);
        $config->method('getSnippetRelease')->willReturn($release);
        $config->method('isLiveHost')->with('shop.example.com')->willReturn($live);
        $version = $this->createMock(Version::class);
        $version->method('getValue')->willReturn('1732701234');
        $request = $this->createMock(Http::class);
        $request->method('getHttpHost')->willReturn('shop.example.com');
        return new Snippet($config, $version, $request);
    }

    public function testTheTag(): void
    {
        $this->assertSame(['src' => self::URL], $this->viewModel(true)->getAttributes());
        $this->assertSame(
            ['src' => self::URL, 'data-release' => '1732701234'],
            $this->viewModel(true, false, Release::STATIC_VERSION)->getAttributes()
        );
    }

    public function testNothingWhenOffOrAlreadyInTheDesignHead(): void
    {
        $this->assertNull($this->viewModel(false)->getAttributes());
        $this->assertNull($this->viewModel(true, true)->getAttributes());
    }

    public function testNothingOnAHostThatIsntLive(): void
    {
        $this->assertNull($this->viewModel(true, false, Release::NONE, false)->getAttributes());
    }
}
