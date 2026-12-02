{{-- F27: lost connection during a transaction (public/js/spideli-network.js, the same file in the four panels). --}}
<script type="text/javascript">
    window.SPIDELI_NET = {!! json_encode([
        'tx' => '(proccessing|processing|process[-_]|[-_]complete$|stripepaymentcallback|giftcard-(stripe|paypal)|extra-pay-|service-charge-|razorpay|provider-subscription/|/buy$)',
        // the pages that pay; "armed": the ones that save the order by themselves, after a payment
        'watch' => (bool)preg_match('#(^|/)([a-z_-]*checkout|pay|pay-[a-z-]+|[a-z-]+-pay|process[_-][a-z_-]+pay|buy-gift-card|rental-orders-detail/.+|transactions|([a-z]+[-_])*success)$#', request()->path()),
        'armed' => (bool)preg_match('#(^|[-_])success$#', request()->path()),
        'texts' => [
            'ok' => trans('lang.net_ok'),
            'offline' => trans('lang.net_offline'),
            'back' => trans('lang.net_back'),
            'offlineTitle' => trans('lang.net_offline_title'),
            'nothingSent' => trans('lang.net_nothing_sent'),
            'unknownTitle' => trans('lang.net_unknown_title'),
            'unknown' => trans('lang.net_unknown'),
            'retry' => trans('lang.net_retry'),
        ],
    ]) !!};
</script>
<script type="text/javascript" src="{{ asset('js/spideli-network.js') }}"></script>
