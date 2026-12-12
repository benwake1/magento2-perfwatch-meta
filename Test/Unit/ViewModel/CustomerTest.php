<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use Magento\Framework\App\Request\Http;
use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\ViewModel\Customer;
use PHPUnit\Framework\TestCase;

class CustomerTest extends TestCase
{
    private function viewModel(bool $enabled, bool $liveHost = true): Customer
    {
        $config = $this->createMock(Config::class);
        $config->method('isCustomerTagEnabled')->willReturn($enabled);
        $config->method('isLiveHost')->with('shop.test')->willReturn($liveHost);
        $request = $this->createMock(Http::class);
        $request->method('getHttpHost')->willReturn('shop.test');
        return new Customer($config, $request);
    }

    public function testItFollowsTheSetting(): void
    {
        $this->assertTrue($this->viewModel(true)->isEnabled());
        $this->assertFalse($this->viewModel(false)->isEnabled());
    }

    public function testAStagingHostGetsNoScript(): void
    {
        $this->assertFalse($this->viewModel(true, false)->isEnabled());
    }

    public function testTheScriptIsTheSameForEveryVisitorAndReadsCustomerDataInTheBrowser(): void
    {
        $script = $this->viewModel(true)->getScript();
        $this->assertSame($script, $this->viewModel(true)->getScript());
        $this->assertStringContainsString("window.PerfWatch.dimension(\"customer\", value)", $script);
        $this->assertStringContainsString("'signed-in' : 'guest'", $script);
        // Hyvä's event and Luma's customer-data module.
        $this->assertStringContainsString('private-content-loaded', $script);
        $this->assertStringContainsString('Magento_Customer/js/customer-data', $script);
        $this->assertStringContainsString('private_content_version', $script, 'guests whose section never loads');
        $this->assertStringContainsString("customerData.get('cart')", $script, 'guests with a cart');
        $this->assertStringNotContainsString('</', $script, 'nothing that could close the <script> tag');
    }
}
