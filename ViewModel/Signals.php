<?php
declare(strict_types=1);

namespace PerfWatch\Meta\ViewModel;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use PerfWatch\Meta\Model\Config;

/**
 * Builds a small inline script that reports Magento timings (performance.measure
 * entries named pw:magento.*, which rum.js sends as custom timings) and
 * add-to-cart micro-conversions (PerfWatch.conversion('micro:add_to_cart')).
 * It works on Luma (RequireJS, jQuery events) and Hyvä (Alpine, window events).
 * Only store config goes into it, so it is the same for every visitor and safe
 * to store in the full-page cache. It does not depend on how rum.js is loaded,
 * so it works with the snippet pasted into the design head too.
 *
 * On Hyvä an add to cart is the cart's item count going up. The last count is kept
 * in localStorage, which every tab shares, so an item added in one tab is not
 * counted again when another tab next loads the cart.
 */
class Signals implements ArgumentInterface
{
    /**
     * The script's body. It runs in a function given "c": whether timings ("t")
     * and add to cart ("a") are on.
     */
    private const SCRIPT = <<<'JS'
var d=document,w=window,done={};
function mark(n){if(!c.t||done[n])return;done[n]=1;
try{performance.measure('pw:magento.'+n,{start:0,end:performance.now()})}catch(e){}}
function pw(f){var i=0;(function p(){var P=w.PerfWatch;
if(P&&typeof P.timing==='function'){try{f(P)}catch(e){}}else if(++i<40){setTimeout(p,250)}})()}
function pageType(){var m=d.querySelector('meta[name="page-type"]');return m?m.getAttribute('content'):''}
function convert(){if(c.a&&pageType()!=='success')pw(function(P){P.conversion('micro:add_to_cart')})}
function once(sel,n){var img=d.querySelector(sel);if(!img)return false;
if(img.complete&&img.naturalWidth)mark(n);else img.addEventListener('load',function(){mark(n)},{once:true});
return true}
w.addEventListener('private-content-loaded',function(e){mark('customer_data');
var data=e.detail&&e.detail.data||{},cart=data.cart;if(!cart)return;mark('minicart');
var q=Number(cart.summary_count)||0,s;
try{s=localStorage.getItem('pw_cart_qty');localStorage.setItem('pw_cart_qty',String(q))}catch(x){return}
if(s!==null&&q>Number(s))convert()});
w.addEventListener('checkout:init:after',function(){mark('checkout')});
w.addEventListener('checkout:step:loaded',function(){mark('checkout_step')});
w.addEventListener('alpine:initialized',function(){
if(d.querySelector('[x-data*="Swatch"],[x-data*="swatch"]'))mark('swatches');once('#gallery img','gallery')});
d.addEventListener('DOMContentLoaded',function(){if(w.hyva||typeof w.require!=='function')return;
w.require(['Magento_Customer/js/customer-data'],function(cd){cd.getInitCustomerData().done(function(){
mark('customer_data');if(d.querySelector('[data-block="minicart"]'))mark('minicart')})});
w.require(['jquery'],function($){$(d).on('ajax:addToCart',convert);
$(d).on('gallery:loaded',function(){mark('gallery')});$(d).on('swatch.initialized',function(){mark('swatches')});
if(d.querySelector('.fotorama__stage img'))once('.fotorama__stage img','gallery')});
if(d.getElementById('checkout-loader')||d.getElementById('checkout')){var i=0,t=setInterval(function(){
if(!d.getElementById('checkout-loader')){clearInterval(t);mark('checkout')}else if(++i>240)clearInterval(t)},250)}
function step(){if(location.hash==='#payment')mark('checkout_step')}w.addEventListener('hashchange',step);step()});
JS;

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
     * The script's body, without the <script> tag.
     *
     * @return string|null the JavaScript, or null for no script
     */
    public function getScript(): ?string
    {
        $timings = $this->config->isTimingsEnabled();
        $addToCart = $this->config->isAddToCartEnabled();
        if (!$timings && !$addToCart) {
            return null;
        }
        // A staging or development copy of the live database: send nothing from it.
        if (!$this->config->isLiveHost((string)$this->request->getHttpHost())) {
            return null;
        }
        return '(function(c){' . self::SCRIPT . sprintf('})({t:%d,a:%d});', (int)$timings, (int)$addToCart);
    }
}
