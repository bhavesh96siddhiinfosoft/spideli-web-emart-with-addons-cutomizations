@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Car Rental: one of the customer's rentals: its state and what happens next, the vehicle, dates, purpose and destination,
     the money (paid and held by Spideli; refunds and the deposit come back to the Spideli wallet), the owner's contact and the
     plate once accepted; cancel before pick-up (R12: free or one day / hour kept, shown before confirming), pay the extras the
     owner added (R14), review after the return (R13). --}}
@php
    use App\Services\RentalShop as Shop;
    $st = Shop::state($b);
    $money = function ($v) use ($currency, $currencyData) { return Shop::amount($v, $currency, $currencyData); };
    $cls = ['requested' => 'warning', 'accepted' => 'primary', 'refused' => 'secondary', 'expired' => 'secondary', 'cancelled' => 'secondary', 'picked_up' => 'info',
        'returned' => 'info', 'disputed' => 'danger', 'completed' => 'success'];
    [$extraIds, $extraSum] = $extras;
@endphp
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:860px">
        <a href="{{ route('rmw.bookings') }}" class="small">&larr; {{ trans('lang.rmw_my_rentals') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ $b['vehicleName'] ?? '' }} <span class="badge badge-{{ $cls[$st] ?? 'secondary' }}" id="rmw_state">{{ trans('lang.rmw_state_' . $st) }}</span></h3>
        <p class="text-muted" id="rmw_next">{{ $b['id'] }} · {{ trans('lang.rmw_next_' . $st, ['time' => Shop::when($b['acceptBy'] ?? null, $zone)]) }}</p>
        @if ($ok)<div class="alert alert-success" id="rmw_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="rmw_error">{{ $error }}</div>@endif
        <div class="row">
            <div class="col-md-7">
                <div class="spd-ev-panel mb-3" id="rmw_details">
                    <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_pickup') }}</span><strong>{{ Shop::when($b['startAt'] ?? null, $zone) }}</strong></div>
                    <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_return') }}</span><strong>{{ Shop::when($b['endAt'] ?? null, $zone) }}</strong></div>
                    <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_rental') }}</span><span>{{ trans(!empty($b['withDriver']) ? 'lang.rmw_with_driver' : 'lang.rmw_without_driver') }} · {{ trans(($b['unit'] ?? '') === 'hour' ? 'lang.rmw_n_hours' : 'lang.rmw_n_days', ['n' => (int)($b['units'] ?? 0)]) }}</span></div>
                    <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_purpose') }}</span><span>{{ in_array($b['purpose'] ?? '', Shop::PURPOSES, true) ? trans('lang.rmw_purpose_' . $b['purpose']) : '' }}</span></div>
                    <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_destination') }}</span><span>{{ $b['destination'] ?? '' }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span>{{ trans('lang.rmw_place') }}</span><span>{{ !empty($b['delivery']['address']) ? trans('lang.rmw_delivered_to', ['address' => $b['delivery']['address']]) : (($l['location']['address'] ?? '') . (!empty($l['location']['city']) ? ', ' . $l['location']['city'] : '')) }}</span></div>
                </div>
                @if ($owner)
                    <div class="spd-ev-panel mb-3" id="rmw_owner"><h6>{{ trans('lang.rmw_owner_contact') }}</h6>
                        <p class="mb-0">{{ $owner['name'] }} · {{ $owner['phone'] }}@if ($l && !empty($l['plate'])) · {{ trans('lang.rmw_plate') }} <strong>{{ $l['plate'] }}</strong>@endif</p></div>
                @endif
                @if (!empty($b['extras']))
                    <div class="spd-ev-panel mb-3" id="rmw_extras"><h6>{{ trans('lang.rmw_extras') }}</h6>
                        @foreach ((array)$b['extras'] as $x)
                            <div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans(($x['kind'] ?? '') === 'km' ? 'lang.rmw_extra_km' : 'lang.rmw_extra_hour') }} × {{ $x['qty'] ?? '' }}</span>
                                <span>{{ $money($x['amount'] ?? 0) }} · {{ !empty($x['paid']) ? trans('lang.rmw_paid') : trans('lang.rmw_to_pay') }}</span></div>
                        @endforeach
                        @if ($extraIds)
                            <form method="POST" action="{{ route('rmw.extras', $b['id']) }}" class="mt-2" id="rmw_extras_form">@csrf
                                @foreach ($methods as $key => $label)<label class="mr-3"><input type="radio" name="method" value="{{ $key }}" {{ $key === array_key_first($methods) ? 'checked' : '' }}> {{ $label }}</label>@endforeach
                                <button type="submit" class="btn btn-primary btn-block mt-1">{{ trans('lang.rmw_pay_extras', ['amount' => $money($extraSum)]) }}</button></form>
                        @endif
                    </div>
                @endif
                @if (!empty($b['damage']['reported']))
                    <div class="spd-ev-panel mb-3" id="rmw_damage"><h6>{{ trans('lang.rmw_damage') }}</h6>
                        <p class="mb-1">{{ $b['damage']['note'] ?? '' }} · {{ trans('lang.rmw_damage_claimed', ['amount' => $money($b['damage']['claimed'] ?? 0)]) }}</p>
                        <p class="small text-muted mb-0">{{ !empty($b['damage']['decision']) ? trans('lang.rmw_damage_decided', ['owner' => $money($b['damage']['decision']['toOwner'] ?? 0), 'back' => $money($b['damage']['decision']['toCustomer'] ?? 0)]) : trans('lang.rmw_damage_wait') }}</p></div>
                @endif
                @if (in_array($st, ['returned', 'disputed', 'completed'], true))
                    <div class="spd-ev-panel mb-3" id="rmw_review">
                        @if (!empty($b['review']))
                            <h6>{{ trans('lang.rmw_your_review') }}</h6><span class="text-warning">{{ str_repeat('★', (int)$b['review']['rating']) }}{{ str_repeat('☆', 5 - (int)$b['review']['rating']) }}</span> {{ $b['review']['comment'] ?? '' }}
                        @else
                            <h6>{{ trans('lang.rmw_review_title') }}</h6>
                            <form method="POST" action="{{ route('rmw.review', $b['id']) }}" id="rmw_review_form">@csrf
                                <select name="rating" class="form-control mb-2" required aria-label="{{ trans('lang.rmw_rating') }}">@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ str_repeat('★', $i) }}</option>@endfor</select>
                                <textarea name="comment" class="form-control mb-2" maxlength="1000" rows="2" placeholder="{{ trans('lang.rmw_comment') }}"></textarea>
                                <button type="submit" class="btn btn-primary">{{ trans('lang.rmw_send_review') }}</button></form>
                        @endif
                    </div>
                @endif
            </div>
            <div class="col-md-5">
                <div class="spd-ev-panel mb-3" id="rmw_money">
                    <h6>{{ trans('lang.rmw_money') }}</h6>
                    <div class="d-flex justify-content-between py-1"><span>{{ trans('lang.rmw_rental') }}</span><span>{{ $money($b['price'] ?? 0) }}</span></div>
                    @if ((float)($b['deliveryFee'] ?? 0) > 0)<div class="d-flex justify-content-between py-1"><span>{{ trans('lang.rmw_delivery') }}</span><span>{{ $money($b['deliveryFee']) }}</span></div>@endif
                    @if ((float)($b['deposit'] ?? 0) > 0)<div class="d-flex justify-content-between py-1"><span>{{ trans('lang.rmw_deposit') }}</span><span>{{ $money($b['deposit']) }} · {{ trans('lang.rmw_deposit_' . (in_array($b['depositStatus'] ?? '', ['held', 'released', 'claimed', 'refunded'], true) ? $b['depositStatus'] : 'held')) }}</span></div>@endif
                    <div class="d-flex justify-content-between py-1 font-weight-bold border-top"><span>{{ trans('lang.rmw_paid_total') }}</span><span>{{ $money($b['payment']['amount'] ?? ((float)($b['total'] ?? 0) + (float)($b['deposit'] ?? 0))) }}</span></div>
                    @if (($b['paymentStatus'] ?? '') === 'refunded' || isset($b['refunded']))<p class="small text-success mb-0" id="rmw_refunded">{{ trans('lang.rmw_refunded_to_wallet', ['amount' => $money($b['refunded'] ?? 0)]) }}</p>@endif
                    <p class="small text-muted mt-2 mb-0">{{ trans('lang.rmw_held_note') }}</p>
                </div>
                @if (in_array($st, ['requested', 'accepted'], true))
                    <div class="spd-ev-panel mb-3" id="rmw_cancel_box">
                        <h6>{{ trans('lang.rmw_cancel') }}</h6>
                        <p class="small mb-2" id="rmw_cancel_terms">{{ $terms['free'] ? trans('lang.rmw_cancel_free', ['amount' => $money($terms['back'])]) : trans('lang.rmw_cancel_late', ['kept' => $money($terms['kept']), 'amount' => $money($terms['back'])]) }}</p>
                        <form method="POST" action="{{ route('rmw.cancel', $b['id']) }}" onsubmit="return confirm({{ json_encode(trans('lang.rmw_cancel_confirm')) }})">@csrf
                            <button type="submit" class="btn btn-outline-danger btn-block">{{ trans('lang.rmw_cancel') }}</button></form>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
