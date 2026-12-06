<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PerfWatch\Meta\Model\Config\Backend\Server;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\TestCase;

class ServerTest extends TestCase
{
    private function field(string $value): Server
    {
        $field = (new ObjectManager($this))->getObject(Server::class, ['snippetUrl' => new SnippetUrl()]);
        $field->setValue($value);
        return $field;
    }

    public function testKeepsOnlyTheOrigin(): void
    {
        $field = $this->field(' https://Perf.example.com:8443/some/path ');
        $field->beforeSave();
        $this->assertSame('https://perf.example.com:8443', $field->getValue());
    }

    public function testAnEmptyFieldIsAllowed(): void
    {
        $field = $this->field('');
        $field->beforeSave();
        $this->assertSame('', $field->getValue());
    }

    public function testPlainHttpIsRefusedSoTheTokenIsNeverSentInClearText(): void
    {
        $this->expectException(LocalizedException::class);
        $this->field('http://perf.example.com')->beforeSave();
    }
}
