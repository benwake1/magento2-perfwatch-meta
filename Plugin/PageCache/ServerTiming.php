<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Plugin\PageCache;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as ResponseHttp;
use PerfWatch\Meta\Model\Config;

/**
 * Adds `Server-Timing: fpc;desc=HIT` or `fpc;desc=MISS` to pages from Magento's
 * built-in full-page cache, so PerfWatch can split page views by cache result.
 *
 * The kernel only runs when the built-in cache is the one in use; with Varnish,
 * set the header in the VCL instead (see the README). On a miss the header is
 * added after the kernel has stored the page, so it never ends up in the cache.
 */
class ServerTiming
{
    private const HEADER = 'Server-Timing';

    /**
     * @var bool Whether the response being processed is one the kernel will store.
     */
    private bool $storing = false;

    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * A page served from the cache.
     *
     * @param Kernel $subject
     * @param ResponseHttp|false $result
     * @return ResponseHttp|false
     */
    public function afterLoad(Kernel $subject, $result)
    {
        if ($result instanceof ResponseHttp && $this->config->isCacheHeaderEnabled()) {
            $result->setHeader(self::HEADER, 'fpc;desc=HIT', false);
        }
        return $result;
    }

    /**
     * Notes whether the kernel is about to store this page.
     *
     * It stores a public, s-maxage response with a 200 or 404, and leaves anything else alone.
     *
     * @param Kernel $subject
     * @param ResponseHttp $response
     * @return null
     */
    public function beforeProcess(Kernel $subject, ResponseHttp $response)
    {
        $header = $response->getHeader('Cache-Control');
        $value = $header instanceof HeaderInterface ? (string)$header->getFieldValue() : '';
        $this->storing = (bool)preg_match('/public.*s-maxage=\d+/', $value)
            && in_array((int)$response->getHttpResponseCode(), [200, 404], true);
        return null;
    }

    /**
     * A page rendered now and stored for next time.
     *
     * @param Kernel $subject
     * @param mixed $result
     * @param ResponseHttp $response
     * @return mixed
     */
    public function afterProcess(Kernel $subject, $result, ResponseHttp $response)
    {
        if ($this->storing && $this->config->isCacheHeaderEnabled()) {
            $response->setHeader(self::HEADER, 'fpc;desc=MISS', false);
        }
        $this->storing = false;
        return $result;
    }
}
