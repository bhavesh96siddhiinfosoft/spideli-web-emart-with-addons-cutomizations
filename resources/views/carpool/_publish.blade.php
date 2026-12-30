{{-- Carpool: "Publish a ride" on the website (user, 11 Dec: as the Poolmate web), Poolmate's four steps in the search card:
     1 route, date, time and car (with "Add vehicle"), 2 stop-overs, 3 passengers, 4 price per seat per part of the route
     (Google directions in the browser; suggested price +- the section's variation), preferences and a note. Needs $pub
     (CarpoolShopController::home; null = signed out), $pubOk, $pubErrors, $today. Posts to carpool.publish (CarpoolPublish). --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\CarpoolPublish;
@endphp
<style>
    .cp-steps { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
    .cp-step-dot { flex: 1; min-width: 120px; border-bottom: 3px solid #e9ecf5; padding: 6px 0; font-size: 13px; font-weight: 600; color: #9aa3b5; }
    .cp-step-dot.active { border-color: var(--ev-accent); color: var(--ev-accent); }
    .cp-step-dot.done { border-color: #8bd3a5; color: #22a06b; }
    .cp-pstep { display: none; }
    .cp-pstep.active { display: block; }
    .cp-plain { display: block; width: 100%; height: 52px; padding: 12px 14px; border: 1px solid #c3d4e9; border-radius: 6px; font-size: 15px; background: #fff; }
    .cp-plain:focus { outline: none; border-color: var(--ev-accent); }
    .cp-vehicle-box { border: 1px dashed #c3d4e9; border-radius: 10px; padding: 16px; margin-top: 12px; background: #fafbfe; }
    .cp-stop { display: flex; align-items: center; gap: 10px; border: 1px solid #e9ecf5; border-radius: 8px; padding: 10px 12px; margin-bottom: 8px; }
    .cp-leg { border: 1px solid #e9ecf5; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; }
    .cp-check { display: flex !important; align-items: center; gap: 10px; font-weight: 500; margin-bottom: 12px !important; cursor: pointer; }
    .cp-check input { width: 18px; height: 18px; }
</style>
@if (!$pub)
    <p class="mb-2"><strong>{{ trans('lang.cp_publish_title') }}</strong></p>
    <p class="text-muted">{{ trans('lang.cp_pub_intro') }}</p>
    <a href="{{ route('login') }}" class="cp-search-btn d-inline-block" id="cp_pub_login" style="margin-top:8px">{{ trans('lang.cp_pub_login') }}</a>
@elseif (!$pub['can'][0])
    <p class="mb-2"><strong>{{ trans('lang.cp_publish_title') }}</strong></p>
    <div class="alert alert-warning" id="cp_pub_blocked">{{ trans('lang.' . $pub['can'][1]) }}</div>
    {{-- (user, 11 Dec) the documents are sent from the website too: the carpool profile, as the Poolmate web --}}
    <a href="{{ route('carpool.profile', ['tab' => 'docs']) }}" class="cp-search-btn d-inline-block" style="margin-top:0" id="cp_pub_profile">{{ trans('lang.cp_pub_go_profile') }}</a>
@else
    @php
        [$makes, $models] = $pub['catalogue'];
        $oldStops = json_decode((string)old('stopsJson', '[]'), true) ?: [];
        $prefs = (array)old('preferences', $pub['prefs']);
        $carList = [];
        foreach ($pub['vehicles'] as $vid => $v) {
            $carList[$vid] = ['label' => trim(($v['makeName'] ?? '') . ' ' . ($v['modelName'] ?? '')) . ' · ' . ($v['plateNumber'] ?? ''), 'seats' => (int)($v['seats'] ?? 5),
                'perKm' => CarpoolPublish::pricePerKm($pub['types'], $v['vehicleTypeId'] ?? '')];
        }
        $perKmByType = [];
        foreach ($pub['types'] as $tid => $t) { $perKmByType[$tid] = CarpoolPublish::pricePerKm($pub['types'], $tid); }
        $cur = $pub['region']['currency'] ?? '';
        $zero = in_array($cur, ['XAF', 'XOF', 'GNF', 'RWF'], true);
    @endphp
    @if ($pubOk)<div class="alert alert-success" id="cp_pub_ok">{{ $pubOk }}</div>@endif
    @if ($pubErrors)<div class="alert alert-danger" id="cp_pub_errors"><ul class="mb-0">@foreach ($pubErrors as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
    <div class="cp-steps" id="cp_pub_steps">
        @foreach ([1 => 'cp_pub_step_route', 2 => 'cp_pub_step_stops', 3 => 'cp_pub_step_passengers', 4 => 'cp_pub_step_price'] as $n => $k)
            <div class="cp-step-dot {{ $n === 1 ? 'active' : '' }}" data-step="{{ $n }}">{{ $n }}. {{ trans('lang.' . $k) }}</div>
        @endforeach
    </div>
    <form method="POST" action="{{ route('carpool.publish') }}" id="cpPublishForm" novalidate>
        @csrf
        <input type="hidden" name="stopsJson" id="cp_b_stops" value="{{ json_encode($oldStops) }}">
        <input type="hidden" name="legKmJson" id="cp_b_legkm" value="[]"><input type="hidden" name="legMinJson" id="cp_b_legmin" value="[]">
        {{-- step 1: route, date, time, car --}}
        <div class="cp-pstep active" data-step="1">
            <div class="form-row">
                <div class="col-md-6 mb-3">
                    <label for="cp_bfrom">{{ trans('lang.cp_leaving_from') }}<span class="text-danger">*</span></label>
                    <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg>
                        <input type="text" id="cp_bfrom" name="fromName" maxlength="120" autocomplete="off" value="{{ old('fromName') }}" placeholder="{{ trans('lang.cp_enter_from') }}"></div>
                    <input type="hidden" name="fromLat" id="cp_bfrom_lat" value="{{ old('fromLat') }}"><input type="hidden" name="fromLng" id="cp_bfrom_lng" value="{{ old('fromLng') }}">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="cp_bto">{{ trans('lang.cp_going_to') }}<span class="text-danger">*</span></label>
                    <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg>
                        <input type="text" id="cp_bto" name="toName" maxlength="120" autocomplete="off" value="{{ old('toName') }}" placeholder="{{ trans('lang.cp_enter_to') }}"></div>
                    <input type="hidden" name="toLat" id="cp_bto_lat" value="{{ old('toLat') }}"><input type="hidden" name="toLng" id="cp_bto_lng" value="{{ old('toLng') }}">
                </div>
            </div>
            <div class="form-row">
                <div class="col-md-3 col-6 mb-3"><label for="cp_bdate">{{ trans('lang.cp_date') }}<span class="text-danger">*</span></label><input type="date" class="cp-plain" id="cp_bdate" name="date" min="{{ $today }}" value="{{ old('date') }}"></div>
                <div class="col-md-3 col-6 mb-3"><label for="cp_btime">{{ trans('lang.cp_time') }}<span class="text-danger">*</span></label><input type="time" class="cp-plain" id="cp_btime" name="time" value="{{ old('time') }}"></div>
                <div class="col-md-6 mb-3">
                    <label for="cp_bvehicle">{{ trans('lang.cp_vehicle') }}<span class="text-danger">*</span></label>
                    <div class="d-flex" style="gap:8px">
                        <select class="cp-plain" id="cp_bvehicle" name="vehicleId">
                            <option value="">{{ trans('lang.cp_select_vehicle') }}</option>
                            @foreach ($carList as $vid => $c)<option value="{{ $vid }}" data-seats="{{ $c['seats'] }}" data-perkm="{{ $c['perKm'] }}" {{ old('vehicleId') === $vid ? 'selected' : '' }}>{{ $c['label'] }}</option>@endforeach
                        </select>
                        <button type="button" class="cp-outline-btn" style="margin:0;white-space:nowrap" id="cp_add_vehicle_btn"><i class="fa fa-plus"></i> {{ trans('lang.cp_add_vehicle') }}</button>
                    </div>
                    @if (!$carList)<div class="small text-muted mt-1" id="cp_no_vehicle">{{ trans('lang.cp_no_vehicle_yet') }}</div>@endif
                </div>
            </div>
            {{-- "Add vehicle" (Poolmate's button), saved at once in carpool_vehicles --}}
            <div class="cp-vehicle-box" id="cp_add_vehicle" style="display:none">
                <div class="font-weight-bold mb-2">{{ trans('lang.cp_add_vehicle') }}</div>
                <div class="alert alert-danger py-2" id="cp_veh_errors" style="display:none"></div>
                <div class="form-row">
                    @if ($pub['types'])
                        <div class="col-md-4 mb-2"><label for="cp_veh_type">{{ trans('lang.cp_veh_type') }}</label><select class="cp-plain" id="cp_veh_type"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($pub['types'] as $tid => $t)<option value="{{ $tid }}">{{ $t['name'] ?? '' }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-4 mb-2"><label for="cp_veh_make">{{ trans('lang.cp_veh_make') }}</label><select class="cp-plain" id="cp_veh_make"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($makes as $mid => $mn)<option value="{{ $mid }}">{{ $mn }}</option>@endforeach</select></div>
                    <div class="col-md-4 mb-2"><label for="cp_veh_model">{{ trans('lang.cp_veh_model') }}</label><select class="cp-plain" id="cp_veh_model"><option value="">{{ trans('lang.cp_choose') }}</option></select></div>
                    <div class="col-md-4 mb-2"><label for="cp_veh_plate">{{ trans('lang.cp_veh_plate') }}</label><input type="text" class="cp-plain" id="cp_veh_plate" maxlength="20"></div>
                    <div class="col-md-4 mb-2"><label for="cp_veh_color">{{ trans('lang.cp_veh_color') }}</label><input type="text" class="cp-plain" id="cp_veh_color" maxlength="30"></div>
                    <div class="col-md-2 col-6 mb-2"><label for="cp_veh_year">{{ trans('lang.cp_veh_year') }}</label><input type="number" class="cp-plain" id="cp_veh_year" min="1980" max="{{ (int)gmdate('Y') + 1 }}"></div>
                    <div class="col-md-2 col-6 mb-2"><label for="cp_veh_seats">{{ trans('lang.cp_veh_seats') }}</label><select class="cp-plain" id="cp_veh_seats">@for ($s = 2; $s <= 9; $s++)<option value="{{ $s }}" {{ $s === 5 ? 'selected' : '' }}>{{ $s }}</option>@endfor</select></div>
                    @if (!$pub['region'] && $pub['regionChoices'])
                        <div class="col-md-4 mb-2"><label for="cp_veh_region">{{ trans('lang.cp_region') }}</label><select class="cp-plain" id="cp_veh_region"><option value="">{{ trans('lang.cp_choose_region') }}</option>@foreach ($pub['regionChoices'] as $rid => $rn)<option value="{{ $rid }}">{{ $rn }}</option>@endforeach</select></div>
                    @endif
                </div>
                <div class="small text-muted mb-2">{{ trans('lang.cp_veh_seats_help') }}</div>
                {{-- the car's photos (user, 11 Dec: as Poolmate, at least one), to Storage carpool_vehicles/{uid}/ --}}
                <label class="mb-2">{{ trans('lang.cp_veh_photos', ['n' => CarpoolPublish::MAX_CAR_PHOTOS]) }}<span class="text-danger">*</span></label>
                <div class="cpu-box mb-3" data-folder="carpool_vehicles" data-name="photos[]" data-max="{{ CarpoolPublish::MAX_CAR_PHOTOS }}" data-prefix="car" id="cp_veh_photos">
                    <div class="cpu-drop"><input type="file" accept="image/jpeg,image/png,image/webp" multiple aria-label="{{ trans('lang.cp_veh_photos', ['n' => CarpoolPublish::MAX_CAR_PHOTOS]) }}">
                        <i class="fa fa-cloud-upload"></i><span>{{ trans('lang.cp_upload_click') }}</span><span class="cpu-hint">{{ trans('lang.cp_upload_hint') }}</span></div>
                    <div class="cpu-previews"></div><div class="cpu-state"></div>
                </div>
                <button type="button" class="cp-search-btn" style="margin-top:0" id="cp_veh_save">{{ trans('lang.cp_veh_save') }}</button>
                <button type="button" class="btn btn-link" id="cp_veh_cancel">{{ trans('lang.cp_cancel') }}</button>
            </div>
            <div class="small text-danger mt-2 cp-step-error" style="display:none"></div>
            <button type="button" class="cp-search-btn cp-next" data-to="2">{{ trans('lang.cp_next') }}</button>
        </div>
        {{-- step 2: stop-overs --}}
        <div class="cp-pstep" data-step="2">
            <label for="cp_bstop">{{ trans('lang.cp_add_stop') }}</label>
            <p class="small text-muted">{{ trans('lang.cp_stop_help', ['n' => CarpoolPublish::MAX_STOPS]) }}</p>
            <div class="cp-icon mb-3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg>
                <input type="text" id="cp_bstop" maxlength="120" autocomplete="off" placeholder="{{ trans('lang.cp_search_city') }}"></div>
            <div id="cp_stop_list"></div>
            <div class="small text-muted" id="cp_no_stops">{{ trans('lang.cp_no_stops') }}</div>
            <button type="button" class="cp-outline-btn cp-prev" style="margin-left:0" data-to="1">{{ trans('lang.cp_back') }}</button>
            <button type="button" class="cp-search-btn cp-next" data-to="3">{{ trans('lang.cp_next') }}</button>
        </div>
        {{-- step 3: passengers --}}
        <div class="cp-pstep" data-step="3">
            <div class="form-row">
                <div class="col-md-4 mb-3"><label for="cp_bseats">{{ trans('lang.cp_pub_seats') }}</label>
                    <select class="cp-plain" id="cp_bseats" name="seats" data-old="{{ old('seats', 3) }}">@for ($s = 1; $s <= CarpoolShop::MAX_SEATS; $s++)<option value="{{ $s }}">{{ trans('lang.cp_seat_n', ['n' => $s]) }}</option>@endfor</select></div>
                <div class="col-md-4 mb-3"><label for="cp_bluggage">{{ trans('lang.cp_luggage') }}</label>
                    <select class="cp-plain" id="cp_bluggage" name="luggage">@for ($s = 0; $s <= CarpoolPublish::MAX_LUGGAGE; $s++)<option value="{{ $s }}" {{ (int)old('luggage', 1) === $s ? 'selected' : '' }}>{{ trans('lang.cp_bags_n', ['n' => $s]) }}</option>@endfor</select></div>
            </div>
            <label class="cp-check" for="cp_bmax2"><input type="checkbox" id="cp_bmax2" name="maxTwoInBack" value="1" {{ old('maxTwoInBack') ? 'checked' : '' }}> {{ trans('lang.cp_max_two_back') }}</label>
            <label class="cp-check" for="cp_bwomen" style="{{ $pub['woman'] ? '' : 'opacity:.55' }}"><input type="checkbox" id="cp_bwomen" name="womenOnly" value="1" {{ old('womenOnly') ? 'checked' : '' }} {{ $pub['woman'] ? '' : 'disabled' }}> {{ trans('lang.cp_women_only') }}</label>
            @if (!$pub['woman'])<p class="small text-muted" style="margin-top:-8px">{{ trans('lang.cp_women_only_help') }}</p>@endif
            <button type="button" class="cp-outline-btn cp-prev" style="margin-left:0" data-to="2">{{ trans('lang.cp_back') }}</button>
            <button type="button" class="cp-search-btn cp-next" data-to="4">{{ trans('lang.cp_next') }}</button>
        </div>
        {{-- step 4: price per seat per part, preferences, note --}}
        <div class="cp-pstep" data-step="4">
            <label>{{ trans('lang.cp_price_per_part') }}@if ($cur !== '') ({{ $cur }})@endif</label>
            {{-- F101: with the section's "any seat price" switch, the suggested price is only a suggestion --}}
            <p class="small text-muted" id="cp_price_help">{{ !empty($pub['settings']['priceIsSuggestion']) ? trans('lang.cp_price_help_free') : trans('lang.cp_price_help', ['pct' => rtrim(rtrim(number_format((float)$pub['settings']['priceVariationPercent'], 1), '0'), '.')]) }}</p>
            <div id="cp_legs"><div class="text-muted small">{{ trans('lang.cp_route_calc') }}</div></div>
            <div class="font-weight-bold mb-3" id="cp_total_line"></div>
            <div class="form-row">
                @foreach (CarpoolShop::PREFERENCES as $topic => $codes)
                    <div class="col-md-3 col-6 mb-3"><label for="cp_pref_{{ $topic }}">{{ trans('lang.cp_pref_title_' . $topic) }}</label>
                        <select class="cp-plain" id="cp_pref_{{ $topic }}" name="preferences[{{ $topic }}]"><option value="">-</option>@foreach ($codes as $c)<option value="{{ $c }}" {{ ($prefs[$topic] ?? '') === $c ? 'selected' : '' }}>{{ trans('lang.cp_pref_' . $topic . '_' . $c) }}</option>@endforeach</select></div>
                @endforeach
            </div>
            <label class="cp-check" for="cp_bsaveprefs"><input type="checkbox" id="cp_bsaveprefs" name="savePreferences" value="1" {{ old('savePreferences', '1') ? 'checked' : '' }}> {{ trans('lang.cp_save_default') }}</label>
            <label for="cp_bnotes">{{ trans('lang.cp_notes') }}</label>
            <textarea class="form-control mb-2" id="cp_bnotes" name="notes" rows="3" maxlength="500" placeholder="{{ trans('lang.cp_notes_ph') }}">{{ old('notes') }}</textarea>
            <div class="small text-danger cp-step-error" style="display:none"></div>
            <button type="button" class="cp-outline-btn cp-prev" style="margin-left:0" data-to="3">{{ trans('lang.cp_back') }}</button>
            <button type="submit" class="cp-search-btn" id="cp_publish_btn" disabled>{{ trans('lang.cp_publish_btn') }}</button>
        </div>
    </form>
    <script>
    (function () {
        var T = {!! json_encode(['required' => trans('lang.cp_pub_fill'), 'place' => trans('lang.cp_choose_place'), 'vehicle' => trans('lang.cp_pub_err_vehicle'), 'past' => trans('lang.cp_pub_err_past'),
            'remove' => trans('lang.cp_remove'), 'routeFail' => trans('lang.cp_route_failed'), 'km' => trans('lang.cp_km'), 'suggested' => trans('lang.cp_suggested'), 'range' => trans('lang.cp_allowed_range'),
            'total' => trans('lang.cp_total_per_seat'), 'saving' => trans('lang.cp_saving'), 'maxStops' => trans('lang.cp_pub_err_stops', ['n' => CarpoolPublish::MAX_STOPS]), 'price' => trans('lang.cp_pub_err_price')]) !!};
        var MODELS = {!! json_encode($models) !!}, PERKM = {!! json_encode($perKmByType) !!};
        var VAR = {{ max(0, min(100, (float)$pub['settings']['priceVariationPercent'])) }} / 100, ZERO = {{ $zero ? 'true' : 'false' }}, MAXSTOPS = {{ CarpoolPublish::MAX_STOPS }};
        var FREE = {{ !empty($pub['settings']['priceIsSuggestion']) ? 'true' : 'false' }};   // F101: any price above 0
        var form = document.getElementById('cpPublishForm'), $ = function (id) { return document.getElementById(id); };
        var stops = JSON.parse($('cp_b_stops').value || '[]');
        function round(v) { return ZERO ? Math.round(v) : Math.round(v * 100) / 100; }
        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
        function go(n) {
            form.querySelectorAll('.cp-pstep').forEach(function (s) { s.classList.toggle('active', s.getAttribute('data-step') === String(n)); });
            document.querySelectorAll('#cp_pub_steps .cp-step-dot').forEach(function (d) { var k = +d.getAttribute('data-step'); d.classList.toggle('active', k === n); d.classList.toggle('done', k < n); });
            if (n === 4) { route(); }
        }
        function stepError(n, msg) { var e = form.querySelector('.cp-pstep[data-step="' + n + '"] .cp-step-error'); if (e) { e.textContent = msg || ''; e.style.display = msg ? '' : 'none'; } return !msg; }
        function check1() {
            if (!$('cp_bfrom').value.trim() || !$('cp_bto').value.trim() || !$('cp_bdate').value || !$('cp_btime').value) { return stepError(1, T.required); }
            if (!$('cp_bfrom_lat').value || !$('cp_bto_lat').value) { return stepError(1, T.place); }
            if (!$('cp_bvehicle').value) { return stepError(1, T.vehicle); }
            var dep = new Date($('cp_bdate').value + 'T' + $('cp_btime').value);
            if (isNaN(dep.getTime()) || dep.getTime() < Date.now() + 30 * 60000) { return stepError(1, T.past); }
            return stepError(1, '');
        }
        form.querySelectorAll('.cp-next').forEach(function (b) { b.addEventListener('click', function () { var to = +b.getAttribute('data-to'); if (to === 2 && !check1()) { return; } go(to); }); });
        form.querySelectorAll('.cp-prev').forEach(function (b) { b.addEventListener('click', function () { go(+b.getAttribute('data-to')); }); });
        /* seats offered: up to the car's seats - 1 */
        function seatsMax() {
            var o = $('cp_bvehicle').selectedOptions[0], max = o && o.getAttribute('data-seats') ? Math.max(1, +o.getAttribute('data-seats') - 1) : {{ CarpoolShop::MAX_SEATS }};
            var sel = $('cp_bseats'), want = +(sel.value || sel.getAttribute('data-old') || 3);
            Array.prototype.forEach.call(sel.options, function (op) { op.hidden = op.disabled = +op.value > max; });
            sel.value = String(Math.min(want, max));
        }
        $('cp_bvehicle').addEventListener('change', seatsMax); seatsMax();
        /* Add vehicle */
        $('cp_add_vehicle_btn').addEventListener('click', function () { $('cp_add_vehicle').style.display = ''; });
        $('cp_veh_cancel').addEventListener('click', function () { $('cp_add_vehicle').style.display = 'none'; });
        $('cp_veh_make').addEventListener('change', function () {
            var mk = this.value, sel = $('cp_veh_model'); sel.innerHTML = '<option value="">' + esc(sel.options[0].text) + '</option>';
            Object.keys(MODELS).forEach(function (id) { if (MODELS[id].makeId === mk) { var o = document.createElement('option'); o.value = id; o.textContent = MODELS[id].name; sel.appendChild(o); } });
        });
        $('cp_veh_save').addEventListener('click', function () {
            var btn = this, body = new FormData();
            body.append('_token', form.querySelector('input[name=_token]').value);
            [['vehicleTypeId', 'cp_veh_type'], ['makeId', 'cp_veh_make'], ['modelId', 'cp_veh_model'], ['plateNumber', 'cp_veh_plate'], ['color', 'cp_veh_color'], ['year', 'cp_veh_year'], ['seats', 'cp_veh_seats'], ['regionId', 'cp_veh_region']]
                .forEach(function (f) { if ($(f[1])) { body.append(f[0], $(f[1]).value); } });
            if (window.cpUploadsBusy && window.cpUploadsBusy()) { return; }
            document.querySelectorAll('#cp_veh_photos input[name="photos[]"]').forEach(function (i) { body.append('photos[]', i.value); });
            btn.disabled = true;
            fetch('{{ route('carpool.vehicles.store') }}', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (x) {
                    btn.disabled = false;
                    if (!x.ok) { $('cp_veh_errors').innerHTML = (x.d.errors || []).map(esc).join('<br>'); $('cp_veh_errors').style.display = ''; return; }
                    var o = document.createElement('option'); o.value = x.d.id; o.textContent = x.d.label; o.setAttribute('data-seats', x.d.seats); o.setAttribute('data-perkm', PERKM[x.d.vehicleTypeId] || '');
                    $('cp_bvehicle').appendChild(o); $('cp_bvehicle').value = x.d.id; seatsMax();
                    $('cp_add_vehicle').style.display = 'none'; $('cp_veh_errors').style.display = 'none'; document.querySelector('#cp_veh_photos .cpu-previews').innerHTML = ''; if ($('cp_no_vehicle')) { $('cp_no_vehicle').style.display = 'none'; }
                })
                .catch(function () { btn.disabled = false; });
        });
        /* stop-overs */
        function drawStops() {
            $('cp_stop_list').innerHTML = stops.map(function (s, i) { return '<div class="cp-stop"><i class="fa fa-map-marker" style="color:var(--ev-accent)"></i><span class="flex-grow-1">' + esc(s.name) + '</span><button type="button" class="btn btn-sm btn-link text-danger cp-stop-del" data-i="' + i + '">' + esc(T.remove) + '</button></div>'; }).join('');
            $('cp_no_stops').style.display = stops.length ? 'none' : '';
            $('cp_b_stops').value = JSON.stringify(stops);
        }
        $('cp_stop_list').addEventListener('click', function (e) { var b = e.target.closest('.cp-stop-del'); if (b) { stops.splice(+b.getAttribute('data-i'), 1); drawStops(); } });
        drawStops();
        /* Google places: from, to, a stop-over */
        var tries = 0, timer = setInterval(function () {
            tries++;
            if (!(window.google && google.maps && google.maps.places)) { if (tries > 60) { clearInterval(timer); } return; }
            clearInterval(timer);
            [['cp_bfrom', 'cp_bfrom_lat', 'cp_bfrom_lng'], ['cp_bto', 'cp_bto_lat', 'cp_bto_lng']].forEach(function (p) {
                var input = $(p[0]); input.addEventListener('input', function () { $(p[1]).value = ''; $(p[2]).value = ''; });
                var ac = new google.maps.places.Autocomplete(input);
                ac.addListener('place_changed', function () { var pl = ac.getPlace(); if (!pl || !pl.geometry || !pl.geometry.location) { return; } input.value = pl.name || pl.formatted_address || input.value; $(p[1]).value = pl.geometry.location.lat(); $(p[2]).value = pl.geometry.location.lng(); });
            });
            var sa = new google.maps.places.Autocomplete($('cp_bstop'));
            sa.addListener('place_changed', function () {
                var pl = sa.getPlace(); if (!pl || !pl.geometry || !pl.geometry.location) { return; }
                if (stops.length >= MAXSTOPS) { alert(T.maxStops); return; }
                stops.push({ name: pl.name || pl.formatted_address, lat: pl.geometry.location.lat(), lng: pl.geometry.location.lng() }); $('cp_bstop').value = ''; drawStops();
            });
        }, 500);
        /* step 4: the parts of the route (Google directions), the suggested price per seat, the allowed range */
        function straight(a, b) { var R = 6371, r = Math.PI / 180, dLa = (b.lat - a.lat) * r, dLo = (b.lng - a.lng) * r; var h = Math.pow(Math.sin(dLa / 2), 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.pow(Math.sin(dLo / 2), 2); return 2 * R * Math.asin(Math.min(1, Math.sqrt(h))); }
        function points() { return [{ name: $('cp_bfrom').value, lat: +$('cp_bfrom_lat').value, lng: +$('cp_bfrom_lng').value }].concat(stops, [{ name: $('cp_bto').value, lat: +$('cp_bto_lat').value, lng: +$('cp_bto_lng').value }]); }
        function drawLegs(pts, kms, mins) {
            var o = $('cp_bvehicle').selectedOptions[0], perKm = o && o.getAttribute('data-perkm') ? +o.getAttribute('data-perkm') : 0;
            var old = {!! json_encode(array_values((array)old('prices', []))) !!};
            $('cp_b_legkm').value = JSON.stringify(kms); $('cp_b_legmin').value = JSON.stringify(mins);
            $('cp_legs').innerHTML = kms.map(function (km, i) {
                var sug = perKm > 0 ? round(km * perKm) : null, lo = sug !== null ? Math.floor(km * perKm * (1 - VAR)) : 1, hi = sug !== null ? Math.ceil(km * perKm * (1 + VAR)) : '';
                if (FREE) { lo = ZERO ? 1 : 0.01; hi = ''; }   // F101: the suggested price only pre-fills the field
                var val = old[i] !== undefined && old[i] !== '' ? old[i] : (sug !== null ? sug : '');
                return '<div class="cp-leg"><div class="d-flex justify-content-between flex-wrap" style="gap:8px"><strong>' + esc(pts[i].name) + ' <i class="fa fa-long-arrow-right"></i> ' + esc(pts[i + 1].name) + '</strong><span class="small text-muted">' + km.toFixed(1) + ' ' + esc(T.km) + '</span></div>'
                    + '<div class="d-flex align-items-center flex-wrap mt-2" style="gap:10px"><input type="number" class="cp-plain cp-leg-price" style="max-width:200px;height:44px" name="prices[]" min="' + lo + '"' + (hi !== '' ? ' max="' + hi + '"' : '') + ' step="' + (ZERO ? '1' : '0.01') + '" value="' + esc(val) + '" required>'
                    + (sug !== null ? '<span class="small text-muted">' + esc(T.suggested) + ': ' + sug + (FREE ? '' : ' · ' + esc(T.range) + ': ' + lo + ' – ' + hi) + '</span>' : '') + '</div></div>';
            }).join('');
            total(); $('cp_publish_btn').disabled = false;
        }
        function total() { var t = 0; form.querySelectorAll('.cp-leg-price').forEach(function (i) { t += +i.value || 0; }); $('cp_total_line').textContent = T.total + ': ' + round(t); }
        form.addEventListener('input', function (e) { if (e.target.classList.contains('cp-leg-price')) { total(); } });
        function route() {
            var pts = points(); $('cp_publish_btn').disabled = true;
            var fallback = function () { drawLegs(pts, pts.slice(1).map(function (p, i) { return Math.round(straight(pts[i], p) * 1.25 * 10) / 10; }), pts.slice(1).map(function (p, i) { return Math.max(1, Math.round(straight(pts[i], p) * 1.25)); })); };
            if (!(window.google && google.maps && google.maps.DirectionsService)) { stepError(4, T.routeFail); fallback(); return; }
            /* Google may refuse (the key's Directions API off), fail or hang, and the newer library rejects a promise instead of
               calling back: whatever comes first, once; else the straight distances x 1.25 after 8 s */
            var done = false, finish = function (fn) { if (!done) { done = true; clearTimeout(wait); fn(); } };
            var failed = function () { finish(function () { stepError(4, T.routeFail); fallback(); }); };
            var wait = setTimeout(failed, 8000);
            try {
                var pr = new google.maps.DirectionsService().route({ origin: { lat: pts[0].lat, lng: pts[0].lng }, destination: { lat: pts[pts.length - 1].lat, lng: pts[pts.length - 1].lng },
                    waypoints: stops.map(function (s) { return { location: { lat: s.lat, lng: s.lng }, stopover: true }; }), travelMode: 'DRIVING' }, function (res, status) {
                    if (status !== 'OK' || !res || !res.routes[0] || res.routes[0].legs.length !== pts.length - 1) { failed(); return; }
                    finish(function () {
                        stepError(4, '');
                        drawLegs(pts, res.routes[0].legs.map(function (l) { return Math.round(l.distance.value / 100) / 10; }), res.routes[0].legs.map(function (l) { return Math.max(1, Math.round(l.duration.value / 60)); }));
                    });
                });
                if (pr && typeof pr.catch === 'function') { pr.catch(failed); }
            } catch (err) { failed(); }
        }
        form.addEventListener('submit', function (e) {
            var bad = false; form.querySelectorAll('.cp-leg-price').forEach(function (i) { if (!(+i.value > 0)) { bad = true; } });
            if (bad || !check1()) { e.preventDefault(); if (bad) { stepError(4, T.price); } return; }
            $('cp_publish_btn').disabled = true; $('cp_publish_btn').textContent = T.saving;
        });
    })();
    </script>
    @include('carpool._uploads', ['uid' => $pub['uid']])
@endif
