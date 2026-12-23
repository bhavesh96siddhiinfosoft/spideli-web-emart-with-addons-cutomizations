@include('layouts.app')
@include('layouts.header')
{{-- #114: a client subscribes to a provider's plan and chooses how to pay (wallet or the client's gateways, #92). In the site's layout
     since 23 Dec (user): the plan on the left, the payment on the right. The amounts and the balance are checked again by the server. --}}
@php
    $cur = $offer['currencyData'];
    $money = function ($v) use ($cur, $offer) { return formatCurrency($v, $cur + ['decimal_degits' => \App\Services\ProviderSubscription::decimals($offer['currency'])]); };
    $plan = $offer['plan'];
    $points = array_values(array_filter(array_map('strval', array_filter((array)($plan['plan_points'] ?? []), 'is_scalar')), 'strlen'));
    $photo = is_string($plan['photo'] ?? null) && preg_match('#^https?://#', $plan['photo']) ? $plan['photo'] : '';
    $period = $offer['days'] === 365 ? trans('lang.provider_sub_per_year') : trans('lang.provider_sub_per_month');
    $providerUrl = route('ondemand-providerdetail', $offer['providerId']);
    $lowBalance = isset($methods['wallet']) && $balance + 0.0001 < $offer['price'];
@endphp
<style>
    .psub-card { background: #fff; border: 1px solid #e9ecef; border-radius: 12px; overflow: hidden; }
    .psub-photo { width: 100%; height: 280px; object-fit: cover; display: block; background: #f5f6f8; }
    .psub-points { list-style: none; padding: 0; margin: 0; }
    .psub-points li { display: flex; align-items: baseline; gap: 10px; padding: 6px 0; }
    .psub-points li i { color: #28a745; }
    .psub-method { display: flex; align-items: center; gap: 10px; border: 1px solid #dee2e6; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px; cursor: pointer; }
    .psub-method.is-on { border-color: #28a745; background: #f6fdf8; }
    .psub-method input { flex: 0 0 auto; margin: 0; }
    .psub-method small { margin-inline-start: auto; white-space: nowrap; }
    @media (min-width: 992px) { .psub-pay { position: sticky; top: 90px; } }
</style>
<div class="siddhi-popular">
    <div class="container py-5">
        <nav class="small mb-3" aria-label="breadcrumb">
            <a href="{{ url('/') }}">{{ trans('lang.provider_sub_home') }}</a> <span class="text-muted">/</span>
            <a href="{{ $providerUrl }}">{{ $offer['providerName'] }}</a> <span class="text-muted">/</span>
            <span class="text-muted">{{ trans('lang.provider_sub_title') }}</span>
        </nav>
        @if ($error)
            <div class="alert alert-danger" id="psub_error">{{ $error }}</div>
        @endif
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="psub-card">
                    @if ($photo !== '')
                        <img class="psub-photo" src="{{ $photo }}" alt="" onerror="this.remove()">
                    @endif
                    <div class="p-4">
                        <h3 class="font-weight-bold mb-1">{{ $plan['title'] ?? '' }}</h3>
                        <p class="text-muted mb-3"><span class="psub-provider"><a href="{{ $providerUrl }}">{{ trans('lang.provider_sub_by', ['name' => $offer['providerName']]) }}</a></span></p>
                        @if (!empty($plan['description']) && is_string($plan['description']))
                            <p class="mb-3" style="white-space:pre-wrap">{{ $plan['description'] }}</p>
                        @endif
                        @if ($points)
                            <h6 class="font-weight-bold mb-2">{{ trans('lang.provider_sub_included') }}</h6>
                            <ul class="psub-points">
                                @foreach ($points as $point)
                                    <li><i class="fa fa-check"></i><span>{{ $point }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="psub-card psub-pay p-4">
                    <div class="d-flex justify-content-between align-items-baseline pb-3 mb-3 border-bottom">
                        <span class="h2 font-weight-bold mb-0">{{ $money($offer['price']) }}</span>
                        <span class="text-muted">{{ $period }}</span>
                    </div>
                    <form method="POST" action="{{ route('provider-subscription.pay', $offer['planId']) }}" id="psub_form">
                        @csrf
                        <h6 class="font-weight-bold mb-3">{{ trans('lang.provider_sub_pay_with') }}</h6>
                        @foreach ($methods as $key => $label)
                            <label class="psub-method {{ $loop->first ? 'is-on' : '' }}">
                                <input type="radio" name="method" value="{{ $key }}" {{ $loop->first ? 'checked' : '' }}>
                                <span>{{ $label }}</span>
                                @if ($key === 'wallet')
                                    <small class="{{ $lowBalance ? 'text-danger' : 'text-muted' }}">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>
                                @endif
                            </label>
                        @endforeach
                        @if (!$methods)
                            <div class="alert alert-warning small">{{ trans('lang.provider_sub_no_method') }}</div>
                        @endif
                        @if ($lowBalance)
                            <div class="alert alert-warning small" id="psub_low">{{ trans('lang.provider_sub_low_balance') }} <a href="{{ route('transactions') }}" class="font-weight-bold">{{ trans('lang.provider_sub_open_wallet') }}</a></div>
                        @endif
                        <button type="submit" class="btn btn-primary btn-lg btn-block" id="psub_submit" {{ $methods ? '' : 'disabled' }}>{{ trans('lang.provider_sub_pay', ['amount' => $money($offer['price'])]) }}</button>
                    </form>
                    <p class="small text-muted mt-3 mb-2">{{ trans('lang.provider_sub_note') }}</p>
                    <a href="{{ $providerUrl }}" class="small">&larr; {{ trans('lang.provider_sub_back') }}</a>
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(function () {
        var low = @json($lowBalance);
        /* The wallet can't be chosen for payment when it holds too little: the button waits for another method. */
        function psubRefresh() {
            var method = $('#psub_form input[name=method]:checked').val();
            $('#psub_form .psub-method').each(function () { $(this).toggleClass('is-on', $(this).find('input').prop('checked')); });
            var blocked = !method || (method === 'wallet' && low);
            $('#psub_low').toggle(method === 'wallet' && low);
            $('#psub_submit').prop('disabled', blocked);
        }
        $('#psub_form').on('change', 'input[name=method]', psubRefresh);
        $('#psub_form').on('submit', function () { $('#psub_submit').prop('disabled', true); });   // one click, one payment
        $(window).on('pageshow', psubRefresh);
        psubRefresh();
        if (typeof spideliMarkAccount === 'function') {
            spideliMarkAccount('.psub-provider', @json((string)$offer['providerId']));
        }
    });
</script>
