<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Plugin\PageCache;

use Laminas\Http\Header\GenericHeader;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Response\Http as ResponseHttp;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Plugin\PageCache\ServerTiming;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ServerTimingTest extends TestCase
{
    private function plugin(bool $on = true, string $method = 'GET'): ServerTiming
    {
        $config = $this->createMock(Config::class);
        $config->method('isCacheHeaderEnabled')->willReturn($on);
        $request = $this->createMock(RequestHttp::class);
        $request->method('isGet')->willReturn($method === 'GET');
        $request->method('isHead')->willReturn($method === 'HEAD');
        return new ServerTiming($config, $request);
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
        $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - 0.25;
        $response->expects($this->once())->method('setHeader')->with(
            'Server-Timing',
            $this->callback(function (string $value): bool {
                $this->assertMatchesRegularExpression('/^fpc;desc=MISS, app;dur=(\d+\.\d)$/', $value);
                preg_match('/dur=([\d.]+)/', $value, $m);
                $this->assertGreaterThanOrEqual(250.0, (float)$m[1]);
                $this->assertLessThan(10000.0, (float)$m[1]);
                return true;
            }),
            false
        );
        $plugin->beforeProcess($kernel, $response);
        $plugin->afterProcess($kernel, null, $response);
    }

    public function testAMissWithoutAStartTimeHasNoDuration(): void
    {
        $saved = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        unset($_SERVER['REQUEST_TIME_FLOAT']);
        try {
            $plugin = $this->plugin();
            $kernel = $this->createMock(Kernel::class);
            $response = $this->response('public, s-maxage=60');
            $response->expects($this->once())->method('setHeader')->with('Server-Timing', 'fpc;desc=MISS', false);
            $plugin->beforeProcess($kernel, $response);
            $plugin->afterProcess($kernel, null, $response);
        } finally {
            if ($saved !== null) {
                $_SERVER['REQUEST_TIME_FLOAT'] = $saved;
            }
        }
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

    public function testAPostIsNeverStoredSoGetsNoHeader(): void
    {
        $plugin = $this->plugin(true, 'POST');
        $kernel = $this->createMock(Kernel::class);
        $response = $this->response('public, s-maxage=60');
        $response->expects($this->never())->method('setHeader');
        $plugin->beforeProcess($kernel, $response);
        $plugin->afterProcess($kernel, null, $response);
    }

    public function testAHeadRequestCountsLikeAGet(): void
    {
        $plugin = $this->plugin(true, 'HEAD');
        $kernel = $this->createMock(Kernel::class);
        $response = $this->response('public, s-maxage=60');
        $response->expects($this->once())->method('setHeader');
        $plugin->beforeProcess($kernel, $response);
        $plugin->afterProcess($kernel, null, $response);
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
