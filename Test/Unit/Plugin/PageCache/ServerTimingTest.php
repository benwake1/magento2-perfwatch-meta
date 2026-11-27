<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Plugin\PageCache;

use Laminas\Http\Header\GenericHeader;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as ResponseHttp;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Plugin\PageCache\ServerTiming;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ServerTimingTest extends TestCase
{
    private function plugin(bool $on = true): ServerTiming
    {
        $config = $this->createMock(Config::class);
        $config->method('isCacheHeaderEnabled')->willReturn($on);
        return new ServerTiming($config);
    }

    /**
     * A response with this Cache-Control header.
     *
     * @return ResponseHttp&MockObject
     */
    private function response(string $cacheControl, int $code = 200): ResponseHttp&MockObject
    {
        $response = $this->getMockBuilder(ResponseHttp::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getHeader', 'getHttpResponseCode', 'setHeader'])
            ->getMock();
        $header = $cacheControl === '' ? false : GenericHeader::fromString('Cache-Control: ' . $cacheControl);
        $response->method('getHeader')->willReturn($header);
        $response->method('getHttpResponseCode')->willReturn($code);
        return $response;
    }

    public function testAPageFromTheCacheIsAHit(): void
    {
        $response = $this->response('');
        $response->expects($this->once())->method('setHeader')->with('Server-Timing', 'fpc;desc=HIT', false);
        $kernel = $this->createMock(Kernel::class);
        $this->assertSame($response, $this->plugin()->afterLoad($kernel, $response));
        $this->assertFalse($this->plugin()->afterLoad($kernel, false));
    }

    public function testAStoredPageIsAMissAndTheHeaderIsAddedAfterStoring(): void
    {
        $plugin = $this->plugin();
        $kernel = $this->createMock(Kernel::class);
        $response = $this->response('public, max-age=86400, s-maxage=86400');
        $response->expects($this->once())->method('setHeader')->with('Server-Timing', 'fpc;desc=MISS', false);
        $plugin->beforeProcess($kernel, $response);
        $plugin->afterProcess($kernel, null, $response);
    }

    public function testAPageTheCacheWontStoreGetsNoHeader(): void
    {
        $plugin = $this->plugin();
        $kernel = $this->createMock(Kernel::class);
        $cases = [['no-store, no-cache, must-revalidate, max-age=0', 200], ['public, s-maxage=60', 500]];
        foreach ($cases as [$cc, $code]) {
            $response = $this->response($cc, $code);
            $response->expects($this->never())->method('setHeader');
            $plugin->beforeProcess($kernel, $response);
            $plugin->afterProcess($kernel, null, $response);
        }
    }

    public function testTurnedOffAddsNothing(): void
    {
        $plugin = $this->plugin(false);
        $kernel = $this->createMock(Kernel::class);
        $response = $this->response('public, s-maxage=60');
        $response->expects($this->never())->method('setHeader');
        $plugin->afterLoad($kernel, $response);
        $plugin->beforeProcess($kernel, $response);
        $plugin->afterProcess($kernel, null, $response);
    }
}
