@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: pay a deal "through Spideli" (C10): Spideli wallet or the region's gateways. Spideli holds the money until
     the deal is done (then the seller is paid, minus Spideli's fee) or cancelled (then it is refunded to the wallet). --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $d = $offer['deal'];
    $money = function ($v) use ($offer) { return Shop::amount($v, $offer['currency'], $offer['currencyData']); };
@endphp
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:640px">
        <a href="{{ route('com.mine', ['tab' => 'deals']) }}" class="small">&larr; {{ trans('lang.cm_tab_deals') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.cm_pay_title', ['code' => $d['itemCode'] ?? '']) }}</h3>
        <p class="text-muted mb-4">{{ $offer['item']['title'] ?? '' }}</p>
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        <form method="POST" action="{{ route('com.deal.pay', $d['id']) }}" class="spd-ev-panel" id="cm_pay_form">@csrf
            <div class="small text-muted">{{ trans('lang.cm_deal_amount') }}</div>
            <div class="font-weight-bold mb-3" style="font-size:24px" id="cm_amount">{{ $money($offer['amount']) }}</div>
            <h6 class="font-weight-bold">{{ trans('lang.provider_sub_pay_with') }}</h6>
            @foreach ($methods as $key => $label)
                <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                    <input type="radio" name="method" value="{{ $key }}" {{ array_key_first($methods) === $key ? 'checked' : '' }}>
                    <span>{{ $label }}</span>
                    @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                </label>
            @endforeach
            <button type="submit" class="btn btn-primary btn-block mt-2" id="cm_pay">{{ trans('lang.cm_pay_amount', ['amount' => $money($offer['amount'])]) }}</button>
            <p class="small text-muted mt-2 mb-0">{{ trans('lang.cm_pay_help') }}</p>
        </form>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
