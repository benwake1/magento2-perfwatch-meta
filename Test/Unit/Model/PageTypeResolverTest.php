<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Test\Unit\Model;

use PerfWatch\Meta\Model\PageTypeResolver;
use PHPUnit\Framework\TestCase;

class PageTypeResolverTest extends TestCase
{
    private function resolver(): PageTypeResolver
    {
        return new PageTypeResolver(
            ['catalog_product_view' => 'product', 'cms_index_index' => 'home'],
            ['customer_' => 'account', 'customer_account_login' => 'login']
        );
    }

    public function testExactMatchWins(): void
    {
        $this->assertSame('product', $this->resolver()->resolve('catalog_product_view'));
        $this->assertSame('home', $this->resolver()->resolve('CMS_Index_Index'));
    }

    public function testLongestPrefixWins(): void
    {
        $this->assertSame('login', $this->resolver()->resolve('customer_account_loginPost'));
        $this->assertSame('account', $this->resolver()->resolve('customer_address_index'));
    }

    public function testUnmappedFallsBackToTheNormalisedActionName(): void
    {
        $this->assertSame('contact_index_index', $this->resolver()->resolve('contact_index_index'));
        $this->assertSame('blog_post_view', $this->resolver()->resolve('blog post.view'));
        $this->assertSame('unknown', $this->resolver()->resolve('  '));
    }
}
