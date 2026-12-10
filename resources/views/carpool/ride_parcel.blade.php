@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool OF3 b (user, 9 Dec; D12–D16): sending a parcel with a traveller. The route, the traveller, the parcel space
     (kg free, price per kg), the parcel's details (category, weight, contents, receiver), the price (the server's) and the
     payment (signed in: wallet or the region's gateways). Spideli keeps the money until the receiver's code is confirmed. --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $ride = $offer['ride'];
    $pts = $offer['points'];
    $money = function ($v) use ($offer) { return RealEstateShop::price($v, $offer['currencyData'], $offer['currency']); };
    $kg = function ($v) { return rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.'); };
    $hours = (int)$offer['settings']['freeCancelHours'];
@endphp
<style>
    .cp-stops { list-style: none; padding: 0; margin: 0; }
    .cp-stops li { position: relative; padding: 0 0 14px 26px; }
    .cp-stops li:before { content: ''; position: absolute; left: 6px; top: 6px; width: 10px; height: 10px; border-radius: 50%; border: 2px solid #c5c8d0; background: #fff; }
    .cp-stops li:after { content: ''; position: absolute; left: 10px; top: 18px; bottom: 0; width: 2px; background: #e5e7eb; }
    .cp-stops li:last-child:after { display: none; }
    .cp-stops li.on:before { border-color: var(--ev-accent); background: var(--ev-accent); }
    .cp-stops li.off { color: #9ca3af; }
    .cp-avatar { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; background: #f3f4f6; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 22px; color: var(--ev-accent); }
</style>
<div class="siddhi-popular">
    <div class="container py-4">
        <a href="{{ url('/') . '?mode=parcel' }}" class="small"><i class="fa fa-arrow-left"></i> {{ trans('lang.cp_back_to_search') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1" id="cp_ride_title"><i class="fa fa-cube" style="color:var(--ev-accent)"></i> {{ $offer['pickup']['name'] }} <i class="fa fa-long-arrow-right" style="color:var(--ev-accent)"></i> {{ $offer['dropoff']['name'] }}</h3>
        <p class="text-muted mb-4">{{ CarpoolShop::display($ride['departureAt']) }}</p>
        @if ($error)<div class="alert alert-danger" id="cp_error">{{ $error }}</div>@endif
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="spd-ev-panel mb-3">
                    <h4 class="spd-ev-h"><i class="fa fa-map-signs"></i>{{ trans('lang.cp_route') }}</h4>
                    <ul class="cp-stops" id="cp_stops">
                        @foreach ($pts as $k => $p)
                            <li class="{{ $k >= $offer['pickupIndex'] && $k <= $offer['dropoffIndex'] ? 'on' : 'off' }}">
                                <strong>{{ $p['name'] }}</strong>
                                @if ($k === 0)<span class="small text-muted"> · {{ CarpoolShop::display($ride['departureAt'], 'H:i') }}</span>@endif
                                @if ($k === $offer['pickupIndex'])<span class="badge badge-light ml-1">{{ trans('lang.cp_parcel_handover') }}</span>@endif
                                @if ($k === $offer['dropoffIndex'])<span class="badge badge-light ml-1">{{ trans('lang.cp_parcel_delivery') }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                    {{-- the Quishiba way (user, 10 Dec): each item type the traveller carries, its price and what is left --}}
                    <div id="cp_parcel_space">
                        @foreach ($offer['offers'] as $o)
                            <div class="d-flex justify-content-between border-top py-2 cp-type-row"><span><i class="fa {{ $o['icon'] }}" style="color:var(--ev-accent)"></i> {{ $o['title'] }}</span>
                                <span class="text-right"><strong style="color:#16a34a">{{ $money($o['price']) }}/{{ trans('lang.cp_per_' . $o['unit']) }}</strong>
                                    <span class="small text-muted d-block">{{ trans('lang.cp_left', ['qty' => App\Services\CarpoolShop::qtyText($o['free'], $o['unit'], $o['bagKg'])]) }}</span></span></div>
                        @endforeach
                    </div>
                </div>
                <div class="spd-ev-panel" id="cp_driver">
                    <h4 class="spd-ev-h"><i class="fa fa-user"></i>{{ trans('lang.cp_traveller') }}</h4>
                    <div class="d-flex align-items-center mb-2" style="gap:12px">
                        @if ($driver['photo'] !== '')<img src="{{ $driver['photo'] }}" alt="" class="cp-avatar">@else<div class="cp-avatar">{{ mb_strtoupper(mb_substr($driver['firstName'] ?: '?', 0, 1)) }}</div>@endif
                        <div>
                            <strong>{{ $driver['firstName'] }}</strong> @if ($driver['verified'])<i class="fa fa-check-circle text-success" title="{{ trans('lang.cp_verified') }}"></i>@endif
                            <div class="small text-muted">@if ($driver['rating'] !== null)<i class="fa fa-star" style="color:#f5a623"></i> {{ $driver['rating'] }} · {{ trans('lang.cp_reviews', ['n' => $driver['reviews']]) }}@else{{ trans('lang.cp_no_reviews') }}@endif</div>
                        </div>
                    </div>
                    @if ($driver['bio'] !== '')<p class="small mb-0" style="white-space:pre-line">{{ $driver['bio'] }}</p>@endif
                </div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="spd-ev-panel">
                    {{-- the part of the route, the item type and the quantity: changing them reloads the server's price --}}
                    <form method="GET" action="{{ route('carpool.ride', $offer['rideId']) }}" id="cp_part_form">
                        <input type="hidden" name="mode" value="parcel">
                        <div class="form-row">
                            <div class="form-group col-6"><label class="small" for="cp_from_i">{{ trans('lang.cp_parcel_handover') }}</label>
                                <select class="form-control" id="cp_from_i" name="from" onchange="this.form.submit()">
                                    @for ($k = 0; $k < count($pts) - 1; $k++)<option value="{{ $k }}" {{ $k === $offer['pickupIndex'] ? 'selected' : '' }}>{{ $pts[$k]['name'] }}</option>@endfor
                                </select></div>
                            <div class="form-group col-6"><label class="small" for="cp_to_i">{{ trans('lang.cp_parcel_delivery') }}</label>
                                <select class="form-control" id="cp_to_i" name="to" onchange="this.form.submit()">
                                    @for ($k = 1; $k < count($pts); $k++)<option value="{{ $k }}" {{ $k === $offer['dropoffIndex'] ? 'selected' : '' }} {{ $k <= $offer['pickupIndex'] ? 'disabled' : '' }}>{{ $pts[$k]['name'] }}</option>@endfor
                                </select></div>
                        </div>
                        @php $it = $offer['offer']; @endphp
                        <div class="form-row">
                            <div class="form-group col-7"><label class="small" for="cp_type_i">{{ trans('lang.cp_parcel_item_type') }}</label>
                                <select class="form-control" id="cp_type_i" name="type" onchange="this.form.qty.value=1;this.form.submit()">
                                    @foreach ($offer['offers'] as $cid => $o)<option value="{{ $cid }}" {{ $cid === $it['categoryId'] ? 'selected' : '' }}>{{ $o['title'] }}</option>@endforeach
                                </select></div>
                            <div class="form-group col-5"><label class="small" for="cp_qty_i">{{ trans('lang.cp_quantity') }} ({{ trans('lang.cp_per_' . $it['unit']) }})</label>
                                <input type="number" class="form-control" id="cp_qty_i" name="qty" min="{{ $it['unit'] === 'kg' ? '0.1' : '1' }}" max="{{ $kg($it['unit'] === 'kg' ? min($it['free'], $offer['parcel']['maxWeightKg']) : $it['free']) }}" step="{{ $it['unit'] === 'kg' ? '0.1' : '1' }}" value="{{ $kg($offer['quantity']) }}" onchange="this.form.submit()"></div>
                        </div>
                    </form>
                    <div class="d-flex justify-content-between small text-muted"><span>{{ $money($it['price']) }} × {{ App\Services\CarpoolShop::qtyText($offer['quantity'], $it['unit'], $it['bagKg']) }}</span></div>
                    <div class="d-flex justify-content-between align-items-center mt-1"><strong>{{ trans('lang.cp_parcel_total') }}</strong><span class="font-weight-bold" style="font-size:22px" id="cp_total">{{ $money($offer['total']) }}</span></div>
                    <p class="small text-muted mt-3" id="cp_terms">{{ trans('lang.cp_parcel_terms', ['h' => $hours]) }}</p>
                    @auth
                        <form method="POST" action="{{ route('carpool.book', $offer['rideId']) }}" id="cp_book_form">
                            @csrf
                            <input type="hidden" name="kind" value="parcel">
                            <input type="hidden" name="from" value="{{ $offer['pickupIndex'] }}"><input type="hidden" name="to" value="{{ $offer['dropoffIndex'] }}">
                            <input type="hidden" name="type" value="{{ $it['categoryId'] }}"><input type="hidden" name="qty" value="{{ $kg($offer['quantity']) }}">
                            <div class="form-group"><label class="small" for="cp_contents">{{ trans('lang.cp_parcel_contents') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="cp_contents" name="contents" maxlength="300" required value="{{ old('contents') }}" placeholder="{{ trans('lang.cp_parcel_contents_ph') }}"></div>
                            <div class="form-row">
                                <div class="form-group col-6"><label class="small" for="cp_rname">{{ trans('lang.cp_receiver_name') }} <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="cp_rname" name="receiverName" maxlength="80" required value="{{ old('receiverName') }}"></div>
                                <div class="form-group col-6"><label class="small" for="cp_rphone">{{ trans('lang.cp_receiver_phone') }} <span class="text-danger">*</span></label>
                                    <input type="tel" class="form-control" id="cp_rphone" name="receiverPhone" maxlength="20" required pattern="\+?[0-9 ]{6,20}" value="{{ old('receiverPhone') }}"></div>
                            </div>
                            <h6 class="font-weight-bold mt-2">{{ trans('lang.provider_sub_pay_with') }}</h6>
                            @foreach ($methods as $key => $label)
                                <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                                    <input type="radio" name="method" value="{{ $key }}" {{ $loop->first ? 'checked' : '' }}>
                                    <span>{{ $label }}</span>
                                    @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                                </label>
                            @endforeach
                            <button type="submit" class="btn btn-primary btn-block mt-2" id="cp_book_btn">{{ trans('lang.cp_parcel_pay', ['amount' => $money($offer['total'])]) }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-primary btn-block mt-3" id="cp_login_btn">{{ trans('lang.cp_login_to_send') }}</a>
                    @endauth
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
