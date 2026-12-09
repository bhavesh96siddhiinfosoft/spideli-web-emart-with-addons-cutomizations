@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool (OF3 a): a ride. The route with its stop-overs, the driver (Poolmate's card: first name, photo, rating, bio,
     travel preferences), the car (no plate before acceptance), the part and seats chosen, the price (the server's), and the
     payment (signed in: wallet or the region's gateways). The money is held until the ride is completed (D3, D8). --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $ride = $offer['ride'];
    $pts = $offer['points'];
    $money = function ($v) use ($offer) { return RealEstateShop::price($v, $offer['currencyData'], $offer['currency']); };
    $free = CarpoolShop::freeSeats($ride);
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
        <a href="{{ url('/') }}" class="small"><i class="fa fa-arrow-left"></i> {{ trans('lang.cp_back_to_search') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1" id="cp_ride_title">{{ $offer['pickup']['name'] }} <i class="fa fa-long-arrow-right" style="color:var(--ev-accent)"></i> {{ $offer['dropoff']['name'] }}</h3>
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
                                @if ($k === $offer['pickupIndex'])<span class="badge badge-light ml-1">{{ trans('lang.cp_pickup') }}</span>@endif
                                @if ($k === $offer['dropoffIndex'])<span class="badge badge-light ml-1">{{ trans('lang.cp_dropoff') }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="small text-muted">
                        @if (is_numeric($ride['distanceKm'] ?? null)){{ trans('lang.cp_distance', ['km' => round((float)$ride['distanceKm'])]) }} · @endif
                        {{ trans('lang.cp_free_seats', ['n' => $free]) }}
                        @if (isset($ride['luggage']) && is_numeric($ride['luggage'])) · {{ trans('lang.cp_luggage', ['n' => (int)$ride['luggage']]) }}@endif
                        @if (!empty($ride['womenOnly'])) · <span class="badge badge-pill" style="background:#fde7f0;color:#b0175b">{{ trans('lang.cp_women_only_badge') }}</span>@endif
                    </div>
                    @if (!empty($ride['notes']) && is_string($ride['notes']))<p class="small mt-2 mb-0" style="white-space:pre-line">{{ mb_substr($ride['notes'], 0, 1000) }}</p>@endif
                </div>
                <div class="spd-ev-panel" id="cp_driver">
                    <h4 class="spd-ev-h"><i class="fa fa-user"></i>{{ trans('lang.cp_driver') }}</h4>
                    <div class="d-flex align-items-center mb-2" style="gap:12px">
                        @if ($driver['photo'] !== '')<img src="{{ $driver['photo'] }}" alt="" class="cp-avatar">@else<div class="cp-avatar">{{ mb_strtoupper(mb_substr($driver['firstName'] ?: '?', 0, 1)) }}</div>@endif
                        <div>
                            <strong>{{ $driver['firstName'] }}</strong> @if ($driver['verified'])<i class="fa fa-check-circle text-success" title="{{ trans('lang.cp_verified') }}"></i>@endif
                            <div class="small text-muted">@if ($driver['rating'] !== null)<i class="fa fa-star" style="color:#f5a623"></i> {{ $driver['rating'] }} · {{ trans('lang.cp_reviews', ['n' => $driver['reviews']]) }}@else{{ trans('lang.cp_no_reviews') }}@endif</div>
                        </div>
                    </div>
                    @if ($driver['bio'] !== '')<p class="small mb-2" style="white-space:pre-line">{{ $driver['bio'] }}</p>@endif
                    @if ($driver['preferences'])<ul class="small text-muted pl-3 mb-2">@foreach ($driver['preferences'] as $t)<li>{{ $t }}</li>@endforeach</ul>@endif
                    @php $car = is_array($ride['vehicle'] ?? null) ? $ride['vehicle'] : []; @endphp
                    @if ($car)<p class="small mb-0"><i class="fa fa-car" style="color:var(--ev-accent)"></i> {{ trim(($car['makeName'] ?? '') . ' ' . ($car['modelName'] ?? '')) }}@if (!empty($car['color'])) · {{ $car['color'] }}@endif</p>@endif
                </div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="spd-ev-panel">
                    {{-- the part of the route and the seats: changing them reloads the server's price --}}
                    <form method="GET" action="{{ route('carpool.ride', $offer['rideId']) }}" id="cp_part_form">
                        <div class="form-row">
                            <div class="form-group col-6"><label class="small" for="cp_from_i">{{ trans('lang.cp_pickup') }}</label>
                                <select class="form-control" id="cp_from_i" name="from" onchange="this.form.submit()">
                                    @for ($k = 0; $k < count($pts) - 1; $k++)<option value="{{ $k }}" {{ $k === $offer['pickupIndex'] ? 'selected' : '' }}>{{ $pts[$k]['name'] }}</option>@endfor
                                </select></div>
                            <div class="form-group col-6"><label class="small" for="cp_to_i">{{ trans('lang.cp_dropoff') }}</label>
                                <select class="form-control" id="cp_to_i" name="to" onchange="this.form.submit()">
                                    @for ($k = 1; $k < count($pts); $k++)<option value="{{ $k }}" {{ $k === $offer['dropoffIndex'] ? 'selected' : '' }} {{ $k <= $offer['pickupIndex'] ? 'disabled' : '' }}>{{ $pts[$k]['name'] }}</option>@endfor
                                </select></div>
                        </div>
                        <div class="form-group"><label class="small" for="cp_seats">{{ trans('lang.cp_seats') }}</label>
                            <select class="form-control" id="cp_seats" name="seats" onchange="this.form.submit()">
                                @for ($s = 1; $s <= min($free, CarpoolShop::MAX_SEATS); $s++)<option value="{{ $s }}" {{ $s === $offer['seats'] ? 'selected' : '' }}>{{ $s }}</option>@endfor
                            </select></div>
                        <noscript><button type="submit" class="btn btn-light btn-sm">{{ trans('lang.cp_update_price') }}</button></noscript>
                    </form>
                    <div class="d-flex justify-content-between small text-muted"><span>{{ trans('lang.cp_seat_price') }}</span><span id="cp_seat_price">{{ $money($offer['seatPrice']) }}</span></div>
                    <div class="d-flex justify-content-between align-items-center mt-1"><strong>{{ trans('lang.cp_total_seats', ['n' => $offer['seats']]) }}</strong><span class="font-weight-bold" style="font-size:22px" id="cp_total">{{ $money($offer['total']) }}</span></div>
                    <p class="small text-muted mt-3" id="cp_terms">{{ trans('lang.cp_terms', ['h' => $hours]) }}</p>
                    @auth
                        <form method="POST" action="{{ route('carpool.book', $offer['rideId']) }}" id="cp_book_form">
                            @csrf
                            <input type="hidden" name="from" value="{{ $offer['pickupIndex'] }}"><input type="hidden" name="to" value="{{ $offer['dropoffIndex'] }}"><input type="hidden" name="seats" value="{{ $offer['seats'] }}">
                            <h6 class="font-weight-bold mt-3">{{ trans('lang.provider_sub_pay_with') }}</h6>
                            @foreach ($methods as $key => $label)
                                <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                                    <input type="radio" name="method" value="{{ $key }}" {{ $loop->first ? 'checked' : '' }}>
                                    <span>{{ $label }}</span>
                                    @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                                </label>
                            @endforeach
                            <button type="submit" class="btn btn-primary btn-block mt-2" id="cp_book_btn">{{ trans('lang.cp_book_pay', ['amount' => $money($offer['total'])]) }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-primary btn-block mt-3" id="cp_login_btn">{{ trans('lang.cp_login_to_book') }}</a>
                    @endauth
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
