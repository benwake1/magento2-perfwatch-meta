<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Plugin\PageCache;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\NotCacheableInterface;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Response\Http as ResponseHttp;
use PerfWatch\Meta\Model\Config;

/**
 * Adds `Server-Timing: fpc;desc=HIT` or `fpc;desc=MISS` to pages from Magento's
 * built-in full-page cache, so PerfWatch can split page views by cache result.
 *
 * The kernel only runs when the built-in cache is the one in use; with Varnish,
 * set the header in the VCL instead (see the README). On a miss the header is
 * added after the kernel has stored the page, so it never ends up in the cache,
 * and it carries `app;dur=<ms>`: how long PHP spent on the request so far, which
 * PerfWatch shows as the backend share of TTFB.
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
     * @param RequestHttp $request
     */
    public function __construct(
        private readonly Config $config,
        private readonly RequestHttp $request
    ) {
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
     * It stores a public, s-maxage response with a 200 or 404 to a GET or HEAD
     * request, unless the response is marked not cacheable, and leaves anything
     * else alone. These are the kernel's own checks, so a page it skips isn't
     * labelled a miss.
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
            && in_array((int)$response->getHttpResponseCode(), [200, 404], true)
            && !$response instanceof NotCacheableInterface
            && ($this->request->isGet() || $this->request->isHead());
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
            $value = 'fpc;desc=MISS';
            $duration = $this->appDuration();
            if ($duration !== null) {
                $value .= ', app;dur=' . $duration;
            }
            $response->setHeader(self::HEADER, $value, false);
        }
        $this->storing = false;
        return $result;
    }

    /**
     * Milliseconds since PHP started on this request, or null when that is unknown.
     *
     * @return string|null
     */
    private function appDuration(): ?string
    {
        $start = $_SERVER['REQUEST_TIME_FLOAT'] ?? null; // phpcs:ignore Magento2.Security.Superglobal
        if (!is_float($start) && !is_int($start)) {
            return null;
        }
        $ms = (microtime(true) - (float)$start) * 1000;
        return $ms >= 0 && $ms < 600000 ? number_format($ms, 1, '.', '') : null;
    }
}
