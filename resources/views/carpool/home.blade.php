@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool (OF3 a, built from Poolmate): the home of a Carpool section. The search (from, to: Google places; date; seats)
     and the rides that fit (CarpoolShopController::home, CarpoolShop::search); without a search, the next rides. Publishing
     a ride is done in the app. --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $today = (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone'))))->format('Y-m-d');
@endphp
<style>
    .cp-search { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px; margin-top: 24px; }
    .cp-search .form-control, .cp-search .btn { height: 42px; }
    .cp-ride { display: block; background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px; margin-bottom: 12px; color: #14142b; }
    .cp-ride:hover { border-color: var(--ev-accent); text-decoration: none; color: #14142b; }
    .cp-time { font-weight: 700; font-size: 18px; }
    .cp-route { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-weight: 600; }
    .cp-route i { color: var(--ev-accent); }
    .cp-price { font-weight: 700; font-size: 18px; color: var(--ev-accent); white-space: nowrap; }
</style>
<div class="siddhi-popular">
    <div class="container py-4">
        <h3 class="font-weight-bold mb-1">{{ trans('lang.cp_find_title') }}</h3>
        <p class="text-muted mb-0">{{ trans('lang.cp_find_text') }}</p>
        @if ($error)<div class="alert alert-danger mt-3">{{ $error }}</div>@endif
        <form method="GET" action="{{ url('/') }}" class="cp-search" id="cpSearch">
            <div class="form-row">
                <div class="col-md-4 mb-2">
                    <input type="text" class="form-control" id="cp_from" name="fromName" maxlength="120" autocomplete="off" value="{{ $q['from']['name'] ?? '' }}" placeholder="{{ trans('lang.cp_leaving_from') }}" aria-label="{{ trans('lang.cp_leaving_from') }}">
                    <input type="hidden" name="fromLat" id="cp_from_lat" value="{{ $q['from']['latitude'] ?? '' }}"><input type="hidden" name="fromLng" id="cp_from_lng" value="{{ $q['from']['longitude'] ?? '' }}">
                </div>
                <div class="col-md-4 mb-2">
                    <input type="text" class="form-control" id="cp_to" name="toName" maxlength="120" autocomplete="off" value="{{ $q['to']['name'] ?? '' }}" placeholder="{{ trans('lang.cp_going_to') }}" aria-label="{{ trans('lang.cp_going_to') }}">
                    <input type="hidden" name="toLat" id="cp_to_lat" value="{{ $q['to']['latitude'] ?? '' }}"><input type="hidden" name="toLng" id="cp_to_lng" value="{{ $q['to']['longitude'] ?? '' }}">
                </div>
                <div class="col-md-2 col-7 mb-2"><input type="date" class="form-control" name="date" id="cp_date" min="{{ $today }}" value="{{ $q['date'] }}" aria-label="{{ trans('lang.cp_date') }}"></div>
                <div class="col-md-1 col-3 mb-2">
                    <select name="seats" class="form-control" aria-label="{{ trans('lang.cp_seats') }}">
                        @for ($s = 1; $s <= CarpoolShop::MAX_SEATS; $s++)<option value="{{ $s }}" {{ $q['seats'] === $s ? 'selected' : '' }}>{{ $s }}</option>@endfor
                    </select>
                </div>
                <div class="col-md-1 col-2 mb-2"><button type="submit" class="btn btn-primary btn-block" aria-label="{{ trans('lang.cp_search') }}"><i class="feather-search"></i></button></div>
            </div>
            <div class="small text-danger" id="cp_place_error" style="display:none">{{ trans('lang.cp_choose_place') }}</div>
        </form>

        <h5 class="font-weight-bold mt-4 mb-3" id="cp_results_title">{{ $searched ? trans('lang.cp_rides_found', ['n' => count($results)]) : trans('lang.cp_next_rides') }}</h5>
        <div id="cp_results">
            @forelse ($results as $r)
                @php
                    $ride = $r['ride'];
                    $pts = CarpoolShop::points($ride);
                    $code = strtoupper((string)($ride['currency'] ?? ''));
                    $url = route('carpool.ride', ['id' => $r['id'], 'from' => $r['pickup'], 'to' => $r['dropoff'], 'seats' => $q['seats']]);
                @endphp
                <a href="{{ $url }}" class="cp-ride">
                    <div class="d-flex justify-content-between align-items-start" style="gap:12px">
                        <div>
                            <div class="cp-time">{{ CarpoolShop::display($ride['departureAt'], 'H:i') }} <small class="text-muted font-weight-normal">{{ CarpoolShop::display($ride['departureAt'], 'D d M Y') }}</small></div>
                            <div class="cp-route mt-1">{{ $pts[$r['pickup']]['name'] }} <i class="fa fa-long-arrow-right"></i> {{ $pts[$r['dropoff']]['name'] }}</div>
                            <div class="small text-muted mt-1">
                                @if ($r['pickup'] > 0 || $r['dropoff'] < count($pts) - 1){{ trans('lang.cp_on_ride', ['from' => $pts[0]['name'], 'to' => $pts[count($pts) - 1]['name']]) }} · @endif
                                {{ trans('lang.cp_free_seats', ['n' => CarpoolShop::freeSeats($ride)]) }}
                                @if (!empty($ride['vehicle']['makeName'])) · {{ trim(($ride['vehicle']['makeName'] ?? '') . ' ' . ($ride['vehicle']['modelName'] ?? '')) }}@endif
                                @if (!empty($ride['womenOnly'])) · <span class="badge badge-pill" style="background:#fde7f0;color:#b0175b">{{ trans('lang.cp_women_only_badge') }}</span>@endif
                            </div>
                        </div>
                        <div class="text-right"><div class="cp-price">{{ RealEstateShop::price($r['seatPrice'], $currencies[$code] ?? [], $code) }}</div><div class="small text-muted">{{ trans('lang.cp_per_seat') }}</div></div>
                    </div>
                </a>
            @empty
                <div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_none">{{ $searched ? trans('lang.cp_none_found') : trans('lang.cp_none_yet') }}</div>
            @endforelse
        </div>
        <p class="small text-muted mt-3">{{ trans('lang.cp_publish_in_app') }}</p>
    </div>
</div>
@include('layouts.footer')
<script>
(function () {
    /* Google places (loaded by the footer): the chosen place's name and coordinates; typing again clears them. */
    var pairs = [['cp_from', 'cp_from_lat', 'cp_from_lng'], ['cp_to', 'cp_to_lat', 'cp_to_lng']];
    pairs.forEach(function (p) {
        var input = document.getElementById(p[0]);
        if (input) { input.addEventListener('input', function () { document.getElementById(p[1]).value = ''; document.getElementById(p[2]).value = ''; }); }
    });
    var tries = 0;
    var timer = setInterval(function () {
        tries++;
        if (!(window.google && google.maps && google.maps.places)) { if (tries > 60) { clearInterval(timer); } return; }
        clearInterval(timer);
        pairs.forEach(function (p) {
            var input = document.getElementById(p[0]);
            if (!input) { return; }
            var ac = new google.maps.places.Autocomplete(input);
            ac.addListener('place_changed', function () {
                var place = ac.getPlace();
                if (!place || !place.geometry || !place.geometry.location) { return; }
                input.value = place.name || place.formatted_address || input.value;
                document.getElementById(p[1]).value = place.geometry.location.lat();
                document.getElementById(p[2]).value = place.geometry.location.lng();
            });
        });
    }, 500);
    var form = document.getElementById('cpSearch');
    if (form) {
        form.addEventListener('submit', function (e) {
            var bad = pairs.some(function (p) { return document.getElementById(p[0]).value.trim() !== '' && document.getElementById(p[1]).value === ''; });
            document.getElementById('cp_place_error').style.display = bad ? '' : 'none';
            if (bad) { e.preventDefault(); }
        });
    }
})();
</script>
@include('layouts.nav')
