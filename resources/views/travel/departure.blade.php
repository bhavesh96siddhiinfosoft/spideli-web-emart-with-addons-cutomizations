@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Travel: one departure (anyone may look) and, for a signed-in customer, the booking: a class, the passengers (1 to 10; each
     gets the next number on the departure, T16), the total, and the payment (Spideli wallet or the region's gateways). --}}
@php
    use App\Services\TravelShop as Shop;
    $money = function ($v) use ($currency, $currencyData) { return Shop::amount($v, $currency, $currencyData); };
    $me = $user ? ['name' => trim(($user['firstName'] ?? '') . ' ' . ($user['lastName'] ?? '')), 'phone' => trim(($user['countryCode'] ?? '') . ' ' . ($user['phoneNumber'] ?? ''))] : null;
    $pax = array_values((array)old('passengers', [$me ?: ['name' => '', 'phone' => '']]));
    $firstOpen = null;
    foreach ((array)($dep['classes'] ?? []) as $c) { if ($firstOpen === null && ($dep['left'][$c['key']] ?? 0) > 0) { $firstOpen = $c['key']; } }
    $chosen = old('classKey', $firstOpen);
@endphp
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:860px">
        <a href="{{ url('/') . '?' . http_build_query(['from' => Shop::city($dep['from'] ?? ''), 'to' => Shop::city($dep['to'] ?? ''), 'date' => $dep['date'] ?? '']) }}" class="small">&larr; {{ trans('lang.trw_back_results') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ Shop::place($dep['from'] ?? []) }} → {{ Shop::place($dep['to'] ?? []) }}</h3>
        <p class="text-muted mb-3" id="trw_when">{{ \DateTimeImmutable::createFromFormat('!Y-m-d', $dep['date'] ?? date('Y-m-d'))->format('D d M Y') }} · <strong>{{ $dep['time'] ?? '' }}</strong>
            @if (Shop::arrival($dep)) · {{ trans('lang.trw_arrives', ['time' => Shop::arrival($dep)]) }}@endif · {{ $dep['company']['name'] ?? '' }}</p>
        @if ($error)<div class="alert alert-danger" id="trw_error">{{ $error }}</div>@endif
        @if (!$onSale)
            <div class="alert alert-warning" id="trw_closed">{{ trans('lang.trw_not_on_sale') }}</div>
        @elseif (!$user)
            <div class="spd-ev-panel" id="trw_signin">
                @foreach ((array)($dep['classes'] ?? []) as $c)<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $c['name'] ?? '' }}</span><span><strong>{{ $money($c['price'] ?? 0) }}</strong> · {{ trans('lang.trw_n_left', ['n' => $dep['left'][$c['key']] ?? 0]) }}</span></div>@endforeach
                <a href="{{ route('login') }}" class="btn btn-primary btn-block mt-3">{{ trans('lang.trw_signin_to_book') }}</a>
            </div>
        @else
            <form method="POST" action="{{ route('trw.book', $dep['id']) }}" class="spd-ev-panel" id="trw_book_form">@csrf
                <h6 class="font-weight-bold">{{ trans('lang.trw_class') }}</h6>
                @foreach ((array)($dep['classes'] ?? []) as $c)
                    @php $left = $dep['left'][$c['key']] ?? 0; @endphp
                    <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer;{{ $left < 1 ? 'opacity:.5' : '' }}">
                        <input type="radio" name="classKey" value="{{ $c['key'] }}" data-price="{{ $c['price'] }}" {{ $left < 1 ? 'disabled' : '' }} {{ $chosen === $c['key'] && $left > 0 ? 'checked' : '' }}>
                        <span class="flex-grow-1">{{ $c['name'] ?? '' }}</span><strong>{{ $money($c['price'] ?? 0) }}</strong><small class="text-muted ml-2">{{ trans('lang.trw_n_left', ['n' => $left]) }}</small>
                    </label>
                @endforeach
                <h6 class="font-weight-bold mt-3">{{ trans('lang.trw_passengers') }}</h6>
                <div id="trw_pax">
                    @foreach ($pax as $i => $p)
                        <div class="form-row mb-2 trw-pax-row">
                            <div class="col-7"><input type="text" class="form-control" name="passengers[{{ $i }}][name]" maxlength="80" value="{{ $p['name'] ?? '' }}" placeholder="{{ trans('lang.trw_passenger_name') }}" {{ $i === 0 ? 'required' : '' }}></div>
                            <div class="col-4"><input type="text" class="form-control" name="passengers[{{ $i }}][phone]" maxlength="20" value="{{ $p['phone'] ?? '' }}" placeholder="{{ trans('lang.trw_phone') }}"></div>
                            <div class="col-1 d-flex align-items-center"><a href="javascript:void(0)" class="text-danger trw-pax-remove" aria-label="{{ trans('lang.trw_remove') }}"><i class="fa fa-times"></i></a></div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="trw_pax_add"><i class="fa fa-user-plus mr-1"></i> {{ trans('lang.trw_add_passenger') }}</button>
                <h6 class="font-weight-bold">{{ trans('lang.provider_sub_pay_with') }}</h6>
                @foreach ($methods as $key => $label)
                    <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                        <input type="radio" name="method" value="{{ $key }}" {{ old('method', array_key_first($methods)) === $key ? 'checked' : '' }}>
                        <span>{{ $label }}</span>
                        @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                    </label>
                @endforeach
                <button type="submit" class="btn btn-primary btn-block mt-2" id="trw_pay">{{ trans('lang.trw_pay') }} <span id="trw_total"></span> {{ $currency }}</button>
                <p class="small text-muted mt-2 mb-0">{{ trans('lang.trw_book_help') }}</p>
            </form>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script>
    (function () {
        var max = {{ Shop::MAX_PASSENGERS }}, ph = {!! json_encode(['name' => trans('lang.trw_passenger_name'), 'phone' => trans('lang.trw_phone')]) !!};
        function total() {
            var price = parseFloat($('input[name=classKey]:checked').data('price')) || 0;
            var n = $('#trw_pax .trw-pax-row').filter(function () { return $(this).find('input:first').val().trim() !== ''; }).length;
            $('#trw_total').text((price * n).toLocaleString());
        }
        $('#trw_pax_add').on('click', function () {
            if ($('#trw_pax .trw-pax-row').length >= max) { return; }
            var i = Date.now();
            $('#trw_pax').append('<div class="form-row mb-2 trw-pax-row"><div class="col-7"><input type="text" class="form-control" name="passengers[' + i + '][name]" maxlength="80"></div>'
                + '<div class="col-4"><input type="text" class="form-control" name="passengers[' + i + '][phone]" maxlength="20"></div>'
                + '<div class="col-1 d-flex align-items-center"><a href="javascript:void(0)" class="text-danger trw-pax-remove"><i class="fa fa-times"></i></a></div></div>');
            $('#trw_pax .trw-pax-row:last input:first').attr('placeholder', ph.name).focus();
            $('#trw_pax .trw-pax-row:last input:last').attr('placeholder', ph.phone);
        });
        $(document).on('click', '.trw-pax-remove', function () { if ($('#trw_pax .trw-pax-row').length > 1) { $(this).closest('.trw-pax-row').remove(); total(); } });
        $(document).on('input change', '#trw_book_form input', total);
        total();
    })();
</script>
