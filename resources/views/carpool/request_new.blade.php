@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool parcels the Quishiba way (user, 10 Dec; D24): a sender posts what they need to send; travellers going that way
     make offers on their rides; the sender accepts one and pays it. --}}
@php
    use App\Services\CarpoolShop;
    $today = (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone'))))->format('Y-m-d');
@endphp
<div class="siddhi-popular">
    <div class="container py-4" style="max-width:820px">
        <a href="{{ url('/') . '?mode=parcel&tab=requests' }}" class="small"><i class="fa fa-arrow-left"></i> {{ trans('lang.cp_back_to_search') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.cp_post_request') }}</h3>
        <p class="text-muted">{{ trans('lang.cp_post_request_help') }}</p>
        @if ($errors_list)<div class="alert alert-danger" id="cp_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('carpool.requests.store') }}" class="spd-ev-panel" id="cpRequestForm">
            @csrf
            <div class="form-row">
                <div class="form-group col-md-6"><label for="cp_rfrom">{{ trans('lang.cp_parcel_from') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cp_rfrom" name="fromName" maxlength="120" autocomplete="off" required value="{{ old('fromName') }}" placeholder="{{ trans('lang.cp_enter_from') }}">
                    <input type="hidden" name="fromLat" id="cp_rfrom_lat" value="{{ old('fromLat') }}"><input type="hidden" name="fromLng" id="cp_rfrom_lng" value="{{ old('fromLng') }}"></div>
                <div class="form-group col-md-6"><label for="cp_rto">{{ trans('lang.cp_parcel_to') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cp_rto" name="toName" maxlength="120" autocomplete="off" required value="{{ old('toName') }}" placeholder="{{ trans('lang.cp_enter_to') }}">
                    <input type="hidden" name="toLat" id="cp_rto_lat" value="{{ old('toLat') }}"><input type="hidden" name="toLng" id="cp_rto_lng" value="{{ old('toLng') }}"></div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6"><label for="cp_rd1">{{ trans('lang.cp_needed_from') }} <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="cp_rd1" name="dateFrom" min="{{ $today }}" required value="{{ old('dateFrom') }}"></div>
                <div class="form-group col-md-6"><label for="cp_rd2">{{ trans('lang.cp_needed_until') }} <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="cp_rd2" name="dateTo" min="{{ $today }}" required value="{{ old('dateTo') }}"></div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6"><label for="cp_rtype">{{ trans('lang.cp_parcel_item_type') }} <span class="text-danger">*</span></label>
                    <select class="form-control" id="cp_rtype" name="categoryId" required>
                        <option value="">{{ trans('lang.cp_choose') }}</option>
                        @foreach ($categories as $cid => $ct)<option value="{{ $cid }}" data-unit="{{ $units[$cid]['unit'] }}" {{ old('categoryId') === $cid ? 'selected' : '' }}>{{ $ct }} ({{ trans('lang.cp_per_' . $units[$cid]['unit']) }}{{ $units[$cid]['unit'] === 'bag' ? ', ' . rtrim(rtrim(number_format((float)$units[$cid]['bagKg'], 1, '.', ''), '0'), '.') . ' kg' : '' }})</option>@endforeach
                    </select></div>
                <div class="form-group col-md-3"><label for="cp_rqty">{{ trans('lang.cp_quantity') }} <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="cp_rqty" name="quantity" min="0.1" max="500" step="0.1" required value="{{ old('quantity', 1) }}"></div>
                <div class="form-group col-md-3"><label for="cp_rbudget">{{ trans('lang.cp_req_budget') }}</label>
                    <input type="number" class="form-control" id="cp_rbudget" name="budget" min="0" step="any" value="{{ old('budget') }}" placeholder="{{ trans('lang.cp_optional') }}"></div>
            </div>
            @if (count($regions) > 1)
                <div class="form-group"><label for="cp_rregion">{{ trans('lang.cp_region') }}</label>
                    <select class="form-control" id="cp_rregion" name="regionId">@foreach ($regions as $rid => $rn)<option value="{{ $rid }}" {{ old('regionId') === $rid ? 'selected' : '' }}>{{ $rn }}</option>@endforeach</select></div>
            @endif
            <div class="form-group"><label for="cp_rcontents">{{ trans('lang.cp_parcel_contents') }} <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="cp_rcontents" name="contents" maxlength="300" required value="{{ old('contents') }}" placeholder="{{ trans('lang.cp_parcel_contents_ph') }}"></div>
            <div class="form-row">
                <div class="form-group col-md-6"><label for="cp_rrname">{{ trans('lang.cp_receiver_name') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cp_rrname" name="receiverName" maxlength="80" required value="{{ old('receiverName') }}"></div>
                <div class="form-group col-md-6"><label for="cp_rrphone">{{ trans('lang.cp_receiver_phone') }} <span class="text-danger">*</span></label>
                    <input type="tel" class="form-control" id="cp_rrphone" name="receiverPhone" maxlength="20" required pattern="\+?[0-9 ]{6,20}" value="{{ old('receiverPhone') }}"></div>
            </div>
            <div class="small text-danger" id="cp_rplace_error" style="display:none">{{ trans('lang.cp_choose_place') }}</div>
            <button type="submit" class="btn btn-primary btn-block" id="cp_request_btn">{{ trans('lang.cp_post_request') }}</button>
        </form>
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
    /* kg to 0.1, items and bags whole */
    var type = document.getElementById('cp_rtype'), qty = document.getElementById('cp_rqty');
    function step() { var o = type.options[type.selectedIndex], kg = !o || o.getAttribute('data-unit') === 'kg' || !o.value; qty.step = kg ? '0.1' : '1'; qty.min = kg ? '0.1' : '1'; }
    if (type && qty) { type.addEventListener('change', step); step(); }
    var form = document.getElementById('cpRequestForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            var bad = pairs.some(function (p) { return document.getElementById(p[1]).value === ''; });
            document.getElementById('cp_rplace_error').style.display = bad ? '' : 'none';
            if (bad) { e.preventDefault(); }
        });
    }
})();
</script>
@include('layouts.nav')
