<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use PerfWatch\Meta\Model\Config;

/**
 * The "customer" dimension: whether the shopper is signed in.
 *
 * The page itself never says so, because it may come from the full-page cache.
 * A small script reads Magento's customer data in the browser instead (the
 * customer section, which Luma, Blank and Hyvä all load as private content)
 * and calls PerfWatch.dimension('customer', 'signed-in' | 'guest').
 */
class Customer implements ArgumentInterface
{
    public const DIMENSION = 'customer';

    /**
     * @param Config $config
     * @param Http $request
     */
    public function __construct(
        private readonly Config $config,
        private readonly Http $request
    ) {
    }

    /**
     * Whether to add the script.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        // A staging or development copy of the live database: send nothing from it.
        return $this->config->isCustomerTagEnabled()
            && $this->config->isLiveHost((string)$this->request->getHttpHost());
    }

    /**
     * The script, the same on every page and for every visitor.
     *
     * It waits for rum.js (loaded async) for up to 10 seconds, then gives up.
     *
     * @return string
     */
    public function getScript(): string
    {
        $dimension = json_encode(self::DIMENSION);
        return <<<JS
(function () {
  var done = false;
  function report(customer) {
    if (done) return;
    done = true;
    var value = customer && customer.firstname ? 'signed-in' : 'guest', tries = 0;
    (function send() {
      if (window.PerfWatch && window.PerfWatch.dimension) window.PerfWatch.dimension({$dimension}, value);
      else if (tries++ < 40) setTimeout(send, 250);
    })();
  }
  // Hyvä: the private content arrives with this event.
  window.addEventListener('private-content-loaded', function (e) {
    report(e.detail && e.detail.data ? e.detail.data.customer : null);
  }, { once: true });
  // Luma and Blank: the customer section from customer-data, once it has loaded.
  if (typeof window.require === 'function' && typeof window.define === 'function' && window.define.amd) {
    window.require(['Magento_Customer/js/customer-data'], function (customerData) {
      var ready = customerData.getInitCustomerData ? customerData.getInitCustomerData() : null;
      var start = function () {
        var section = customerData.get('customer');
        var check = function (c) { if (c && c.data_id) report(c); };
        check(section());
        if (done) return;
        section.subscribe(check);
        // A guest's customer section often never loads. Signing in always sets
        // private_content_version, so without it this is a guest. Signing in also
        // loads every section in one reply, so once the cart section is there
        // (kept from an earlier page or reloaded now), the customer section would
        // be too. Otherwise give the section a few seconds to arrive.
        if (ready) {
          var cart = customerData.get('cart');
          var onCart = function (c) { if (c && c.data_id) setTimeout(function () { report(section()); }, 0); };
          onCart(cart());
          cart.subscribe(onCart);
        }
        var signedOut = document.cookie.indexOf('private_content_version=') === -1;
        setTimeout(function () { report(section()); }, signedOut ? 0 : 3000);
      };
      if (ready) ready.done(start); else start();
    });
  }
})();
JS;
    }
}
