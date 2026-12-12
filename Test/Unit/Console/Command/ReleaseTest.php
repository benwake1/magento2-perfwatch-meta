<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Console\Command;

use Magento\Framework\App\View\Deployment\Version;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\ClientFactory;
use PerfWatch\Meta\Console\Command\Release;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ReleaseTest extends TestCase
{
    /** @var Curl&MockObject */
    private Curl $curl;

    /** @var array<string, string> */
    private array $headers = [];

    protected function setUp(): void
    {
        putenv('PERFWATCH_DEPLOY_TOKEN');
        $this->curl = $this->createMock(Curl::class);
        $this->curl->method('addHeader')->willReturnCallback(function (string $name, string $value): void {
            $this->headers[$name] = $value;
        });
    }

    /**
     * The command with this token saved and this server found.
     *
     * @param string $savedToken
     * @param string|null $server
     * @return CommandTester
     */
    private function tester(
        string $savedToken = 'enc:saved',
        ?string $server = 'https://perf.example.com'
    ): CommandTester {
        $config = $this->createMock(Config::class);
        $config->method('getEncryptedDeployToken')->willReturn($savedToken);
        $config->method('getReleaseServer')->willReturn($server);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(fn (string $v) => str_replace('enc:', '', $v));
        $version = $this->createMock(Version::class);
        $version->method('getValue')->willReturn('1764240000');
        $factory = $this->createMock(ClientFactory::class);
        $factory->method('create')->willReturn($this->curl);
        return new CommandTester(new Release($config, $encryptor, $version, $factory, new SnippetUrl()));
    }

    public function testMarksTheStaticVersionWithTheSavedToken(): void
    {
        $this->curl->expects($this->once())->method('post')
            ->with('https://perf.example.com/api/deploys', ['release' => '1764240000', 'note' => 'Checkout fix']);
        $this->curl->method('getStatus')->willReturn(201);

        $tester = $this->tester();
        $this->assertSame(0, $tester->execute(['--note' => ' Checkout fix ']));
        $this->assertSame('Bearer saved', $this->headers['Authorization']);
        $this->assertStringContainsString('Marked release 1764240000', $tester->getDisplay());
    }

    public function testANamedReleaseTheOptionTokenAndServer(): void
    {
        $this->curl->expects($this->once())->method('post')
            ->with('https://other.example.com/api/deploys', ['release' => 'v1.4.0']);
        $this->curl->method('getStatus')->willReturn(201);

        $tester = $this->tester();
        $code = $tester->execute([
            'name' => 'v1.4.0',
            '--token' => 'given',
            '--server' => 'https://other.example.com/x',
        ]);
        $this->assertSame(0, $code);
        $this->assertSame('Bearer given', $this->headers['Authorization']);
    }

    public function testTheEnvironmentTokenComesBeforeTheSavedOne(): void
    {
        putenv('PERFWATCH_DEPLOY_TOKEN=from-env');
        $this->curl->method('getStatus')->willReturn(201);
        $this->tester()->execute([]);
        putenv('PERFWATCH_DEPLOY_TOKEN');
        $this->assertSame('Bearer from-env', $this->headers['Authorization']);
    }

    public function testFailsWithoutATokenOrServer(): void
    {
        $this->curl->expects($this->never())->method('post');
        $tester = $this->tester('');
        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('No deploy token', $tester->getDisplay());

        $tester = $this->tester('enc:saved', null);
        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('No https PerfWatch server', $tester->getDisplay());
    }

    public function testAPlainHttpServerIsRefused(): void
    {
        $this->curl->expects($this->never())->method('post');
        $tester = $this->tester();
        $this->assertSame(1, $tester->execute(['--server' => 'http://perf.example.com']));
        $this->assertStringContainsString('--server must be an https URL', $tester->getDisplay());
    }

    public function testAnUnknownTokenSaysSo(): void
    {
        $this->curl->method('getStatus')->willReturn(401);
        $tester = $this->tester();
        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('doesn\'t know this deploy token', $tester->getDisplay());
    }

    public function testATurnedDownReleaseShowsPerfWatchsMessageAsPlainText(): void
    {
        $this->curl->method('getStatus')->willReturn(422);
        $this->curl->method('getBody')->willReturn('{"message":"<info>Bad</info> name\u001b[2J"}');
        $tester = $this->tester();
        $this->assertSame(1, $tester->execute([]));
        $display = $tester->getDisplay();
        $this->assertStringContainsString('turned the release down: <info>Bad</info> name', $display);
        $this->assertStringNotContainsString("\e", $display);
    }

    public function testAnUnreachableServerSaysWhyAsPlainText(): void
    {
        $this->curl->method('post')->willThrowException(new \Exception("<comment>refused</comment>\r\n"));
        $tester = $this->tester();
        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('<comment>refused</comment>', $tester->getDisplay());
    }
}
