<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\ViewModel;

use PerfWatch\Meta\Model\Config;
use PerfWatch\Meta\ViewModel\Customer;
use PHPUnit\Framework\TestCase;

class CustomerTest extends TestCase
{
    private function viewModel(bool $enabled): Customer
    {
        $config = $this->createMock(Config::class);
        $config->method('isCustomerTagEnabled')->willReturn($enabled);
        return new Customer($config);
    }

    public function testItFollowsTheSetting(): void
    {
        $this->assertTrue($this->viewModel(true)->isEnabled());
        $this->assertFalse($this->viewModel(false)->isEnabled());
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
        $this->assertStringNotContainsString('</', $script, 'nothing that could close the <script> tag');
    }
}
