@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Travel: rebook a cancelled or missed ticket (T10) or move a ticket to another departure of the same route (T12), within its
     validity: the company's fee and, when the new price is higher, the difference (T17: nothing back when lower). --}}
@php
    use App\Services\TravelShop as Shop;
    $money = function ($v) use ($currency, $currencyData) { return Shop::amount($v, $currency, $currencyData); };
    $b = $booking;
@endphp
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:860px">
        <a href="{{ route('trw.trip', $b['id']) }}" class="small">&larr; {{ $b['id'] }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.trw_change_title') }}</h3>
        <p class="text-muted">{{ Shop::place($b['from'] ?? []) }} → {{ Shop::place($b['to'] ?? []) }} · {{ $b['className'] ?? '' }} · {{ trans('lang.trw_n_passengers', ['n' => count((array)($b['passengers'] ?? []))]) }}</p>
        <p class="small text-muted">{{ trans('lang.trw_change_help', ['date' => Shop::display($b['validUntil'] ?? null, 'd M Y')]) }}</p>
        @if ($error)<div class="alert alert-danger" id="trw_error">{{ $error }}</div>@endif
        @if (!$options)
            <p class="text-muted py-4" id="trw_no_options">{{ trans('lang.trw_no_options') }}</p>
        @else
            <form method="POST" action="{{ route('trw.move.save', $b['id']) }}" class="spd-ev-panel" id="trw_change_form">@csrf
                <h6 class="font-weight-bold">{{ trans('lang.trw_new_departure') }}</h6>
                @foreach ($options as $id => $o)
                    <label class="d-flex align-items-center border rounded p-2 mb-2 flex-wrap" style="gap:8px;cursor:pointer">
                        <input type="radio" name="departureId" value="{{ $id }}" data-total="{{ $o['cost']['total'] }}" {{ $loop->first ? 'checked' : '' }}>
                        <span class="flex-grow-1">{{ $o['date'] ?? '' }} · <strong>{{ $o['time'] ?? '' }}</strong> <small class="text-muted">{{ trans('lang.trw_n_left', ['n' => $o['left']]) }}</small></span>
                        <small class="text-muted">{{ trans('lang.trw_fee') }} {{ $money($o['cost']['fee']) }} · {{ trans('lang.trw_difference') }} {{ $money($o['cost']['diff']) }}</small>
                        <strong>{{ $money($o['cost']['total']) }}</strong>
                    </label>
                @endforeach
                <div id="trw_pay_box">
                    <h6 class="font-weight-bold mt-3">{{ trans('lang.provider_sub_pay_with') }}</h6>
                    @foreach ($methods as $key => $label)
                        <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                            <input type="radio" name="method" value="{{ $key }}" {{ array_key_first($methods) === $key ? 'checked' : '' }}>
                            <span>{{ $label }}</span>
                            @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="btn btn-primary btn-block mt-2" id="trw_change_btn">{{ trans('lang.trw_change_confirm') }}</button>
            </form>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script>
    $(function () {
        function sync() { var t = parseFloat($('input[name=departureId]:checked').data('total')) || 0; $('#trw_pay_box').toggle(t > 0); }
        $(document).on('change', 'input[name=departureId]', sync); sync();
    });
</script>
