@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool parcels (user, 10 Dec; D24): a sender posts what they need to send; travellers going that way make offers on
     their rides; the sender accepts one and pays it. Laid out as the reference's "Create a Search" (cards: route, dates,
     parcel, receiver); the region is the signed-in customer's (a badge, not a choice) and the receiver's phone takes its
     dial code (fixed); what is in the parcel is a text area (user, 10 Dec). --}}
@php
    use App\Services\CarpoolShop;
    $today = (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone'))))->format('Y-m-d');
    $kg = function ($n) { return rtrim(rtrim(number_format((float)$n, 1, '.', ''), '0'), '.'); };
@endphp
<style>
    .cpr-bar { background: #f7f8fa; border-bottom: 1px solid #eceef3; }
    .cpr-bar h3 { font-weight: 700; }
    .cpr-back { position: absolute; left: 0; top: 50%; transform: translateY(-50%); color: #1f2433; font-size: 20px; }
    .cpr-card { background: #fff; border: 1px solid #e9ecf5; border-radius: 16px; padding: 22px 24px 8px; margin-bottom: 18px; }
    .cpr-card h5 { font-weight: 600; font-size: 17px; margin-bottom: 16px; }
    .cpr-card h5 i { color: var(--ev-accent); width: 20px; }
    .cpr-card label { font-weight: 600; font-size: 14px; }
    .cpr-card .form-control { background: #f7f8fa; border: 1px solid #e3e6ee; border-radius: 10px; min-height: 46px; }
    .cpr-card textarea.form-control { min-height: 96px; }
    .cpr-icon { position: relative; }
    .cpr-icon > i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--ev-accent); }
    .cpr-icon > .form-control { padding-left: 40px; }
    .cpr-region { display: inline-flex; align-items: center; gap: 6px; background: #eef0f5; color: #3d4457; border-radius: 20px; padding: 5px 14px; font-size: 14px; font-weight: 600; cursor: default; }
    .cpr-phone { display: flex; }
    .cpr-phone .cpr-dial { display: flex; align-items: center; padding: 0 14px; background: #eef0f5; border: 1px solid #e3e6ee; border-right: 0; border-radius: 10px 0 0 10px; font-weight: 600; color: #3d4457; }
    .cpr-phone .form-control { border-radius: 0 10px 10px 0; }
    .cpr-submit { border-radius: 12px; padding: 13px; font-weight: 600; font-size: 16px; }
</style>
<div class="cpr-bar mb-4">
    <div class="container py-3 position-relative text-center" style="max-width:1000px">
        <a href="{{ url('/') . '?mode=parcel&tab=requests' }}" class="cpr-back" title="{{ trans('lang.cp_back_to_search') }}"><i class="fa fa-arrow-left"></i></a>
        <h3 class="mb-0">{{ trans('lang.cp_post_request') }}</h3>
    </div>
</div>
<div class="siddhi-popular">
    <div class="container pb-5" style="max-width:1000px">
        <p class="text-muted text-center">{{ trans('lang.cp_post_request_help') }}</p>
        @if ($errors_list)<div class="alert alert-danger" id="cp_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        @if (!$region && $regionChoices)
            {{-- the account's region is not one of the section's (user, 11 Dec): the customer picks one of them --}}
            <form method="GET" action="{{ route('carpool.requests.new') }}" class="cpr-card" id="cp_region_pick">
                <h5><i class="fa fa-globe"></i> {{ trans('lang.cp_region') }}</h5>
                <p class="text-muted small">{{ trans('lang.cp_req_region_pick') }}</p>
                <div class="d-flex flex-wrap" style="gap:8px">
                    <select name="regionId" class="form-control" style="max-width:320px" required aria-label="{{ trans('lang.cp_region') }}">
                        <option value="">{{ trans('lang.cp_choose_region') }}</option>
                        @foreach ($regionChoices as $rid => $rname)<option value="{{ $rid }}">{{ $rname }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">{{ trans('lang.cp_continue') }}</button>
                </div>
            </form>
        @elseif (!$region)
            <div class="alert alert-warning" id="cp_no_region">{{ trans('lang.cp_err_no_region') }}</div>
        @else
        <form method="POST" action="{{ route('carpool.requests.store') }}" id="cpRequestForm">
            @csrf
            <input type="hidden" name="regionId" value="{{ $region['id'] }}">
            {{-- Route --}}
            <div class="cpr-card">
                <div class="d-flex justify-content-between align-items-start flex-wrap" style="gap:8px">
                    <h5><i class="fa fa-map-marker"></i> {{ trans('lang.cp_req_route') }}</h5>
                    <span class="cpr-region" id="cp_rregion" title="{{ trans('lang.cp_req_region_help') }}"><i class="fa fa-globe"></i> {{ trans('lang.cp_region') }}: {{ $region['name'] }}</span>
                </div>
                <div class="form-group"><label for="cp_rfrom">{{ trans('lang.cp_parcel_from') }} <span class="text-danger">*</span></label>
                    <div class="cpr-icon"><i class="fa fa-map-marker"></i><input type="text" class="form-control" id="cp_rfrom" name="fromName" maxlength="120" autocomplete="off" required value="{{ old('fromName') }}" placeholder="{{ trans('lang.cp_enter_from') }}"></div>
                    <input type="hidden" name="fromLat" id="cp_rfrom_lat" value="{{ old('fromLat') }}"><input type="hidden" name="fromLng" id="cp_rfrom_lng" value="{{ old('fromLng') }}"></div>
                <div class="form-group"><label for="cp_rto">{{ trans('lang.cp_parcel_to') }} <span class="text-danger">*</span></label>
                    <div class="cpr-icon"><i class="fa fa-map-marker"></i><input type="text" class="form-control" id="cp_rto" name="toName" maxlength="120" autocomplete="off" required value="{{ old('toName') }}" placeholder="{{ trans('lang.cp_enter_to') }}"></div>
                    <input type="hidden" name="toLat" id="cp_rto_lat" value="{{ old('toLat') }}"><input type="hidden" name="toLng" id="cp_rto_lng" value="{{ old('toLng') }}"></div>
                <div class="small text-danger mb-3" id="cp_rplace_error" style="display:none">{{ trans('lang.cp_choose_place') }}</div>
            </div>
            {{-- Dates --}}
            <div class="cpr-card">
                <h5><i class="fa fa-calendar"></i> {{ trans('lang.cp_req_dates') }}</h5>
                <div class="form-row">
                    <div class="form-group col-md-6"><label for="cp_rd1">{{ trans('lang.cp_needed_from') }} <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="cp_rd1" name="dateFrom" min="{{ $today }}" required value="{{ old('dateFrom') }}"></div>
                    <div class="form-group col-md-6"><label for="cp_rd2">{{ trans('lang.cp_needed_until') }} <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="cp_rd2" name="dateTo" min="{{ $today }}" required value="{{ old('dateTo') }}"></div>
                </div>
            </div>
            {{-- Parcel details --}}
            <div class="cpr-card">
                <h5><i class="fa fa-cube"></i> {{ trans('lang.cp_req_parcel_details') }}</h5>
                <div class="form-group"><label for="cp_rcontents">{{ trans('lang.cp_parcel_contents') }} <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="cp_rcontents" name="contents" maxlength="500" rows="3" required placeholder="{{ trans('lang.cp_parcel_contents_ph') }}">{{ old('contents') }}</textarea></div>
                <div class="form-group"><label for="cp_rtype">{{ trans('lang.cp_parcel_item_type') }} <span class="text-danger">*</span></label>
                    <select class="form-control" id="cp_rtype" name="categoryId" required>
                        <option value="">{{ trans('lang.cp_choose') }}</option>
                        @foreach ($categories as $cid => $ct)<option value="{{ $cid }}" data-unit="{{ $units[$cid]['unit'] }}" data-max="{{ $units[$cid]['unit'] === 'kg' ? $kg($maxKg[$cid]) : '' }}" {{ old('categoryId') === $cid ? 'selected' : '' }}>{{ $ct }} ({{ trans('lang.cp_per_' . $units[$cid]['unit']) }}{{ $units[$cid]['unit'] === 'bag' ? ', ' . $kg($units[$cid]['bagKg']) . ' kg' : '' }}{{ $units[$cid]['unit'] === 'kg' ? ', max ' . $kg($maxKg[$cid]) . ' kg' : '' }})</option>@endforeach
                    </select></div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label for="cp_rqty">{{ trans('lang.cp_quantity') }} <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="cp_rqty" name="quantity" min="0.1" max="500" step="0.1" required value="{{ old('quantity', 1) }}"></div>
                    <div class="form-group col-md-6"><label for="cp_rbudget">{{ trans('lang.cp_req_budget') }}@if ($region['currency'] !== '') ({{ $region['currency'] }})@endif</label>
                        <input type="number" class="form-control" id="cp_rbudget" name="budget" min="0" step="any" value="{{ old('budget') }}" placeholder="{{ trans('lang.cp_optional') }}"></div>
                </div>
            </div>
            {{-- Receiver --}}
            <div class="cpr-card">
                <h5><i class="fa fa-user"></i> {{ trans('lang.cp_req_receiver') }}</h5>
                <div class="form-row">
                    <div class="form-group col-md-6"><label for="cp_rrname">{{ trans('lang.cp_receiver_name') }} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="cp_rrname" name="receiverName" maxlength="80" required value="{{ old('receiverName') }}"></div>
                    <div class="form-group col-md-6"><label for="cp_rrphone">{{ trans('lang.cp_receiver_phone') }} <span class="text-danger">*</span></label>
                        <div class="cpr-phone">
                            @if ($region['dialCode'] !== '')<span class="cpr-dial" id="cp_rdial" title="{{ trans('lang.cp_req_region_help') }}">+{{ $region['dialCode'] }}</span>@endif
                            <input type="tel" class="form-control" id="cp_rrphone" name="receiverPhone" maxlength="16" required inputmode="numeric"
                                   pattern="{{ $region['dialCode'] !== '' ? '[0-9 ]{5,16}' : '\+?[0-9 ]{6,20}' }}" value="{{ old('receiverPhone') }}"></div></div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block cpr-submit" id="cp_request_btn">{{ trans('lang.cp_post_request') }}</button>
        </form>
        @endif
    </div>
</div>
@include('layouts.footer')
<script>
(function () {
    /* Google places (loaded by the footer): the chosen place's name and coordinates; typing again clears them. */
    var pairs = [['cp_rfrom', 'cp_rfrom_lat', 'cp_rfrom_lng'], ['cp_rto', 'cp_rto_lat', 'cp_rto_lng']];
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
    /* kg to 0.1 up to the item type's maximum, items and bags whole */
    var type = document.getElementById('cp_rtype'), qty = document.getElementById('cp_rqty');
    function step() {
        var o = type.options[type.selectedIndex], kg = !o || o.getAttribute('data-unit') === 'kg' || !o.value, max = o ? o.getAttribute('data-max') : '';
        qty.step = kg ? '0.1' : '1'; qty.min = kg ? '0.1' : '1'; qty.max = kg && max ? max : (kg ? '500' : '50');
    }
    if (type && qty) { type.addEventListener('change', step); step(); }
    var form = document.getElementById('cpRequestForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            var bad = pairs.some(function (p) { return document.getElementById(p[1]).value === ''; });
            document.getElementById('cp_rplace_error').style.display = bad ? '' : 'none';
            if (bad) { e.preventDefault(); document.getElementById('cp_rfrom').focus(); }
        });
    }
})();
</script>
@include('layouts.nav')
