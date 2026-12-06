<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model;

use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\HTTP\ClientInterface;
use PerfWatch\Meta\Model\RumStatus;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\TestCase;

class RumStatusTest extends TestCase
{
    private const URL = 'https://perf.example.com/rum.js?key=abcdefghij0123456789&sample=0.5';

    /**
     * The status when PerfWatch answers like this.
     *
     * @return array{state: string, last_seen: string|null}
     */
    private function check(int $status, string $body, ?\Exception $error = null): array
    {
        $client = $this->createMock(ClientInterface::class);
        $get = $client->expects($this->once())->method('get')
            ->with('https://perf.example.com/api/rum-status?key=abcdefghij0123456789');
        if ($error) {
            $get->willThrowException($error);
        }
        $client->method('getStatus')->willReturn($status);
        $client->method('getBody')->willReturn($body);
        $factory = $this->createMock(ClientFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($client);
        return (new RumStatus($factory, new SnippetUrl()))->check(self::URL);
    }

    public function testReceivingWithTheLastPageView(): void
    {
        $this->assertSame(
            ['state' => RumStatus::RECEIVING, 'last_seen' => '2026-11-27T10:04:00Z'],
            $this->check(200, '{"site":true,"receiving":true,"last_seen":"2026-11-27T10:04:00Z"}')
        );
    }

    public function testWaitingUnknownAndUnreachable(): void
    {
        $waiting = $this->check(200, '{"site":true,"receiving":false,"last_seen":null}');
        $this->assertSame(RumStatus::WAITING, $waiting['state']);
        $this->assertSame(RumStatus::UNKNOWN_KEY, $this->check(404, '{"site":false}')['state']);
        // An older PerfWatch has no /api/rum-status: its 404 page isn't about the key.
        $this->assertSame(RumStatus::UNSUPPORTED, $this->check(404, '<html>Not Found</html>')['state']);
        $this->assertSame(RumStatus::UNREACHABLE, $this->check(502, 'Bad gateway')['state']);
        $this->assertSame(RumStatus::UNREACHABLE, $this->check(200, '<html>')['state']);
        $this->assertSame(RumStatus::UNREACHABLE, $this->check(0, '', new \Exception('timed out'))['state']);
    }
}
