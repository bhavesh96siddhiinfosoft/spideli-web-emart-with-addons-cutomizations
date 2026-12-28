@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Car Rental marketplace: the home of a Rental section (client's point 79, R6), replacing the old type + package page. The top
     banners, the search (where, pick-up date and time, days or hours, with / without driver) with filters (type, gearbox, fuel,
     seats, max price per day) and the sort (price, distance, newest), then the published vehicles free on those dates (all of
     them when no date is given), as cards. Rendered by the server (RentalShopController::home). --}}
@php
    use App\Services\RentalShop as Shop;
    $money = function ($v, $cur) use ($currencies) { $cur = strtoupper((string)$cur); return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
    $q = array_filter(['date' => $f['date'] ?? '', 'time' => $f['time'] ?? '', 'unit' => $f['unit'] ?? '', 'days' => $f['days'] ?? '', 'hours' => $f['hours'] ?? '', 'driver' => $f['driver'] ?? ''], function ($v) { return $v !== '' && $v !== null; });
@endphp
<style>
    .rm-search { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 18px; margin-top: 24px; }
    .rm-search .form-control, .rm-search .btn { height: 44px; }
    .rm-search label { font-size: 12px; color: #6b7280; margin-bottom: 2px; }
    .rm-card .spd-ev-title { font-size: 16px; }
    .rm-card .rm-specs { font-size: 12px; color: #6b7280; margin-bottom: 6px; }
    .rm-card .rm-specs span { display: inline-block; margin-right: 8px; }
</style>
<div class="siddhi-home-page rental-market-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $bn)
                        @php $link = \App\Services\EventShop::bannerLink($bn); @endphp
                        <div class="banner-item" data-regions="{{ implode(',', (array)($bn['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $bn['web_banner'] ?? ($bn['photo'] ?? '') }}" alt=""></a></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
    <div class="ecommerce-content multi-vendore-content section-content">
        <div class="container pb-5">
            @if ($error)<div class="alert alert-danger mt-4">{{ $error }}</div>@endif
            @if (session('rmw_error'))<div class="alert alert-danger mt-4" id="rmw_error">{{ session('rmw_error') }}</div>@endif
            <form method="GET" action="{{ url('/') }}" class="rm-search" id="rmSearch">
                <h4 class="font-weight-bold mb-1">{{ trans('lang.rmw_search_title') }}</h4>
                <p class="small text-muted mb-3">{{ trans('lang.rmw_search_help') }}@if ($region) <span class="badge badge-light ml-1" id="rmw_region_note"><i class="fa fa-map-marker"></i> {{ $region['name'] }}</span>@endif</p>
                <div class="form-row">
                    <div class="col-md-3 mb-2"><label for="rmw_city">{{ trans('lang.rmw_where') }}</label>
                        <input type="text" name="city" id="rmw_city" class="form-control" list="rmw_cities" value="{{ $f['city'] ?? '' }}" placeholder="{{ trans('lang.rmw_city') }}">
                        <datalist id="rmw_cities">@foreach ($cities as $c)<option value="{{ $c }}">@endforeach</datalist></div>
                    <div class="col-md-2 mb-2"><label for="rmw_date">{{ trans('lang.rmw_pickup_date') }}</label><input type="date" name="date" id="rmw_date" class="form-control" value="{{ $f['date'] ?? '' }}" min="{{ $today }}"></div>
                    <div class="col-md-2 mb-2"><label for="rmw_time">{{ trans('lang.rmw_pickup_time') }}</label><input type="time" name="time" id="rmw_time" class="form-control" value="{{ $f['time'] ?? '09:00' }}"></div>
                    <div class="col-md-2 mb-2"><label for="rmw_unit">{{ trans('lang.rmw_rent_by') }}</label>
                        <select name="unit" id="rmw_unit" class="form-control"><option value="day" {{ ($f['unit'] ?? '') === 'day' ? 'selected' : '' }}>{{ trans('lang.rmw_by_day') }}</option><option value="hour" {{ ($f['unit'] ?? '') === 'hour' ? 'selected' : '' }}>{{ trans('lang.rmw_by_hour') }}</option></select></div>
                    <div class="col-md-1 mb-2 rmw-days"><label for="rmw_days">{{ trans('lang.rmw_days') }}</label><input type="number" name="days" id="rmw_days" class="form-control" min="1" max="{{ Shop::MAX_DAYS }}" value="{{ $f['days'] ?? 1 }}"></div>
                    <div class="col-md-1 mb-2 rmw-hours"><label for="rmw_hours">{{ trans('lang.rmw_hours') }}</label><input type="number" name="hours" id="rmw_hours" class="form-control" min="1" max="{{ Shop::MAX_HOURS }}" value="{{ $f['hours'] ?? 4 }}"></div>
                    <div class="col-md-2 mb-2"><label for="rmw_driver">{{ trans('lang.rmw_driver') }}</label>
                        <select name="driver" id="rmw_driver" class="form-control"><option value="">{{ trans('lang.rmw_driver_any') }}</option>
                            <option value="without" {{ ($f['driver'] ?? '') === 'without' ? 'selected' : '' }}>{{ trans('lang.rmw_without_driver') }}</option>
                            <option value="with" {{ ($f['driver'] ?? '') === 'with' ? 'selected' : '' }}>{{ trans('lang.rmw_with_driver') }}</option></select></div>
                </div>
                <div class="form-row">
                    <div class="col-md-2 mb-2"><select name="type" class="form-control" aria-label="{{ trans('lang.rmw_type') }}"><option value="">{{ trans('lang.rmw_type') }}: {{ trans('lang.all') }}</option>
                        @foreach ($types as $id => $n)<option value="{{ $id }}" {{ ($f['type'] ?? '') === $id ? 'selected' : '' }}>{{ $n }}</option>@endforeach</select></div>
                    <div class="col-md-2 mb-2"><select name="gearbox" class="form-control" aria-label="{{ trans('lang.rmw_gearbox') }}"><option value="">{{ trans('lang.rmw_gearbox') }}: {{ trans('lang.all') }}</option>
                        @foreach (Shop::GEARBOXES as $g)<option value="{{ $g }}" {{ ($f['gearbox'] ?? '') === $g ? 'selected' : '' }}>{{ trans('lang.rmw_gearbox_' . $g) }}</option>@endforeach</select></div>
                    <div class="col-md-2 mb-2"><select name="fuel" class="form-control" aria-label="{{ trans('lang.rmw_fuel') }}"><option value="">{{ trans('lang.rmw_fuel') }}: {{ trans('lang.all') }}</option>
                        @foreach (Shop::FUELS as $g)<option value="{{ $g }}" {{ ($f['fuel'] ?? '') === $g ? 'selected' : '' }}>{{ trans('lang.rmw_fuel_' . $g) }}</option>@endforeach</select></div>
                    <div class="col-md-2 mb-2"><input type="number" name="seats" class="form-control" min="0" max="60" value="{{ ($f['seats'] ?? 0) ?: '' }}" placeholder="{{ trans('lang.rmw_min_seats') }}" aria-label="{{ trans('lang.rmw_min_seats') }}"></div>
                    <div class="col-md-2 mb-2"><input type="number" name="maxPrice" class="form-control" min="0" value="{{ $f['maxPrice'] ?? '' }}" placeholder="{{ trans('lang.rmw_max_price') }}" aria-label="{{ trans('lang.rmw_max_price') }}"></div>
                    <div class="col-md-1 mb-2"><select name="sort" class="form-control" aria-label="{{ trans('lang.rmw_sort') }}">
                        @foreach (['price', 'distance', 'newest'] as $s)<option value="{{ $s }}" {{ ($f['sort'] ?? '') === $s ? 'selected' : '' }}>{{ trans('lang.rmw_sort_' . $s) }}</option>@endforeach</select></div>
                    <div class="col-md-1 mb-2"><button type="submit" class="btn btn-primary btn-block" aria-label="{{ trans('lang.rmw_search') }}"><i class="feather-search"></i></button></div>
                </div>
            </form>
            <section class="mt-4" id="rmw_results">
                <h5 class="font-weight-bold mb-3">{{ ($f['date'] ?? '') !== '' ? trans('lang.rmw_free_then', ['n' => count($rows)]) : trans('lang.rmw_all_vehicles', ['n' => count($rows)]) }}</h5>
                <div class="row spd-ev-grid" id="rmw_vehicles">
                    @forelse ($rows as $id => $l)
                        @php $link = route('rmw.vehicle', $id) . ($q ? '?' . http_build_query($q) : ''); $photo = (string)($l['photos'][0] ?? ''); @endphp
                        <div class="col-lg-3 col-md-4 col-sm-6 pro-list rm-card" data-vehicle="{{ $id }}">
                            <div class="spd-ev-card">
                                <a href="{{ $link }}" class="spd-ev-img"><img alt="" src="{{ $photo }}">
                                    <span class="spd-ev-pill">@if (!empty($l['withDriver']))<span class="badge badge-dark">{{ trans('lang.rmw_with_driver') }}</span>@endif
                                        @if (!empty($l['instantBooking']))<span class="badge badge-success"><i class="fa fa-bolt"></i> {{ trans('lang.rmw_instant') }}</span>@endif</span></a>
                                <div class="spd-ev-body">
                                    <span class="spd-ev-cat">{{ $types[$l['vehicleTypeId'] ?? ''] ?? '' }}@if (is_numeric($l['rating'] ?? null)) · <i class="fa fa-star text-warning"></i> {{ $l['rating'] }} ({{ (int)($l['reviewsCount'] ?? 0) }})@endif</span>
                                    <h6 class="spd-ev-title"><a href="{{ $link }}">{{ Shop::vehicleName($l) }}</a></h6>
                                    <div class="rm-specs"><span><i class="fa fa-users"></i> {{ (int)($l['seats'] ?? 0) }}</span><span><i class="fa fa-cogs"></i> {{ trans('lang.rmw_gearbox_' . (in_array($l['gearbox'] ?? '', Shop::GEARBOXES, true) ? $l['gearbox'] : 'manual')) }}</span>
                                        <span><i class="fa fa-map-marker"></i> {{ $l['location']['city'] ?? '' }}{{ $l['distance'] !== null ? ' · ' . $l['distance'] . ' km' : '' }}</span></div>
                                    <div class="spd-ev-foot">
                                        <span class="spd-ev-price">@if ($l['price'] !== null)<small>{{ trans('lang.rmw_per_day_from') }}</small><strong>{{ $money($l['price'], $l['currency'] ?? '') }}</strong>@endif</span>
                                        <a href="{{ $link }}" class="spd-ev-btn">{{ trans('lang.rmw_view') }}</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="col-12 text-muted text-center py-5" id="rmw_none">{{ trans('lang.rmw_none') }}</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>
@include('layouts.footer')
<script>
    (function () {
        var unit = document.getElementById('rmw_unit');
        function show() { var h = unit.value === 'hour'; document.querySelector('.rmw-days').style.display = h ? 'none' : ''; document.querySelector('.rmw-hours').style.display = h ? '' : 'none'; }
        unit.addEventListener('change', show); show();
    })();
</script>
@include('layouts.nav')
