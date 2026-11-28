<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model\Config\Backend;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PerfWatch\Meta\Model\Config\Backend\Snippet;
use PerfWatch\Meta\Model\SnippetUrl;
use PHPUnit\Framework\TestCase;

class SnippetTest extends TestCase
{
    private function field(string $value): Snippet
    {
        $field = (new ObjectManager($this))->getObject(Snippet::class, ['snippetUrl' => new SnippetUrl()]);
        $field->setValue($value);
        return $field;
    }

    public function testKeepsOnlyTheUrl(): void
    {
        $field = $this->field(
            '<script async src="https://perf.example.com/rum.js?key=abcdefghij0123456789&amp;conv=1"></script>'
        );
        $field->beforeSave();
        $this->assertSame('https://perf.example.com/rum.js?key=abcdefghij0123456789&conv=1', $field->getValue());
    }

    public function testAnEmptyFieldIsAllowed(): void
    {
        $field = $this->field('   ');
        $field->beforeSave();
        $this->assertSame('', $field->getValue());
    }

    public function testAnythingElseIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->field('<script>alert(1)</script>')->beforeSave();
    }
}
