@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Car Rental: one vehicle (anyone may look) and, for a signed-in customer, the booking (R1, R7, R9, R11): with or without driver
     (what the owner offers), by the day or the hour, the pick-up date and time, what the vehicle is for and where the customer
     goes, the driving licence for self-drive, delivery for the owner's fee, the total and the deposit (held by Spideli), the
     payment (Spideli wallet or the region's gateways). The next 60 days show the days already taken. The plate and the owner's
     contact are shown only once the booking is accepted. --}}
@php
    use App\Services\RentalShop as Shop;
    $money = function ($v) use ($currency, $currencyData) { return Shop::amount($v, $currency, $currencyData); };
    $p = is_array($l['prices'] ?? null) ? $l['prices'] : [];
    $dayNo = Shop::dayPrice($l, false); $dayWith = Shop::dayPrice($l, true); $hour = Shop::hourPrice($l);
    $hourMin = max((int)$settings['hourMin'], (int)($p['hourMin'] ?? 0));
    $old = function ($k, $d = '') use ($q) { return old($k, $q[$k] ?? $d); };
    $driver = old('withDriver', ($q['driver'] ?? '') === 'with' ? '1' : (($q['driver'] ?? '') === 'without' ? '0' : ($dayNo !== null ? '0' : '1')));
    $unit = $old('unit', 'day') === 'hour' && $hour !== null ? 'hour' : 'day';
    $start = new DateTimeImmutable($today, $zone);
@endphp
<style>
    .rm-photos img { width: 100%; height: 320px; object-fit: cover; border-radius: 14px; }
    .rm-thumbs img { width: 90px; height: 64px; object-fit: cover; border-radius: 8px; cursor: pointer; margin: 6px 6px 0 0; }
    .rm-cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; font-size: 12px; text-align: center; }
    .rm-cal div { padding: 6px 0; border-radius: 6px; background: #e6f4ea; }
    .rm-cal div.taken { background: #fce8e6; color: #9b1c1c; text-decoration: line-through; }
    .rm-cal div.empty { background: transparent; }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:1000px">
        <a href="{{ url('/') . ($q ? '?' . http_build_query($q) : '') }}" class="small">&larr; {{ trans('lang.rmw_back_results') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1" id="rmw_title">{{ Shop::vehicleName($l) }}</h3>
        <p class="text-muted mb-3">{{ $types[$l['vehicleTypeId'] ?? ''] ?? '' }} · {{ $l['location']['city'] ?? '' }}
            @if (is_numeric($l['rating'] ?? null)) · <i class="fa fa-star text-warning"></i> {{ $l['rating'] }} ({{ (int)($l['reviewsCount'] ?? 0) }})@endif
            · {{ ($l['ownerType'] ?? '') === 'company' ? ($owner[2]['name'] ?? '') : trans('lang.rmw_owner_driver') }}</p>
        @if ($error)<div class="alert alert-danger" id="rmw_error">{{ $error }}</div>@endif
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="rm-photos"><img id="rmw_main_photo" src="{{ $l['photos'][0] ?? '' }}" alt=""></div>
                <div class="rm-thumbs">@foreach (array_slice((array)($l['photos'] ?? []), 0, 10) as $ph)@if (is_string($ph))<img src="{{ $ph }}" alt="" onclick="document.getElementById('rmw_main_photo').src=this.src">@endif @endforeach</div>
                <div class="spd-ev-panel mt-3">
                    <h5>{{ trans('lang.rmw_the_vehicle') }}</h5>
                    <p class="mb-1"><i class="fa fa-users"></i> {{ trans('lang.rmw_n_seats', ['n' => (int)($l['seats'] ?? 0)]) }} · {{ trans('lang.rmw_gearbox_' . (in_array($l['gearbox'] ?? '', Shop::GEARBOXES, true) ? $l['gearbox'] : 'manual')) }}
                        · {{ trans('lang.rmw_fuel_' . (in_array($l['fuel'] ?? '', Shop::FUELS, true) ? $l['fuel'] : 'petrol')) }}{{ !empty($l['color']) ? ' · ' . $l['color'] : '' }}</p>
                    @if (!empty($l['features']))<p class="mb-1" id="rmw_features">@foreach ((array)$l['features'] as $fid)@if (isset($features[$fid]))<span class="badge badge-light mr-1"><i class="fa fa-check text-success"></i> {{ $features[$fid] }}</span>@endif @endforeach</p>@endif
                    @if (!empty($l['description']))<p class="mb-0" style="white-space:pre-line">{{ $l['description'] }}</p>@endif
                </div>
                <div class="spd-ev-panel mt-3" id="rmw_prices">
                    <h5>{{ trans('lang.rmw_prices') }}</h5>
                    @if ($dayNo !== null)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_without_driver') }}</span><strong>{{ $money($dayNo) }} {{ trans('lang.rmw_per_day') }}</strong></div>@endif
                    @if ($dayWith !== null)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_with_driver') }}</span><strong>{{ $money($dayWith) }} {{ trans('lang.rmw_per_day') }}</strong></div>@endif
                    @if ($hour !== null)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_by_hour') }}</span><strong>{{ $money($hour) }} {{ trans('lang.rmw_per_hour') }} <small class="text-muted">({{ trans('lang.rmw_min_hours', ['n' => $hourMin]) }})</small></strong></div>@endif
                    @if (is_numeric($p['deposit'] ?? null) && $p['deposit'] > 0)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_deposit') }}</span><span>{{ $money($p['deposit']) }} <small class="text-muted">{{ trans('lang.rmw_deposit_note') }}</small></span></div>@endif
                    @if (!empty($l['delivery']))<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_delivery') }}</span><span>{{ $money($p['deliveryFee'] ?? 0) }}</span></div>@endif
                    @if (is_numeric($p['kmPerDay'] ?? null) && $p['kmPerDay'] > 0)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ trans('lang.rmw_km_limit') }}</span><span>{{ trans('lang.rmw_km_per_day', ['n' => (int)$p['kmPerDay']]) }}{{ is_numeric($p['extraKm'] ?? null) ? ' · ' . trans('lang.rmw_extra_km_price', ['price' => $money($p['extraKm'])]) : '' }}</span></div>@endif
                    @if (is_numeric($p['extraHour'] ?? null) && $p['extraHour'] > 0)<div class="d-flex justify-content-between py-1"><span>{{ trans('lang.rmw_late_return') }}</span><span>{{ trans('lang.rmw_extra_hour_price', ['price' => $money($p['extraHour'])]) }}</span></div>@endif
                    <p class="small text-muted mt-2 mb-0">{{ trans('lang.rmw_cancel_rule', ['h' => $settings['freeCancelHours']]) }}</p>
                </div>
                <div class="spd-ev-panel mt-3">
                    <h5>{{ trans('lang.rmw_availability') }}</h5>
                    <div class="rm-cal" id="rmw_calendar">
                        @for ($i = 0; $i < (int)$start->format('N') - 1; $i++)<div class="empty"></div>@endfor
                        @for ($i = 0; $i < 60; $i++)
                            @php $d = $start->modify('+' . $i . ' days')->format('Y-m-d'); @endphp
                            <div class="{{ isset($taken[$d]) ? 'taken' : '' }}" title="{{ $d }}">{{ substr($d, 8, 2) }}/{{ substr($d, 5, 2) }}</div>
                        @endfor
                    </div>
                    <p class="small text-muted mt-2 mb-0">{{ trans('lang.rmw_availability_help') }}</p>
                </div>
                @if ($reviews)
                    <div class="spd-ev-panel mt-3" id="rmw_reviews"><h5>{{ trans('lang.rmw_reviews') }}</h5>
                        @foreach ($reviews as $r)<div class="border-bottom py-2"><span class="text-warning">{{ str_repeat('★', (int)$r['rating']) }}{{ str_repeat('☆', 5 - (int)$r['rating']) }}</span> <strong>{{ $r['name'] }}</strong><div class="small">{{ $r['comment'] ?? '' }}</div></div>@endforeach
                    </div>
                @endif
            </div>
            <div class="col-lg-5">
                @if (!$user)
                    <div class="spd-ev-panel" id="rmw_signin"><p>{{ trans('lang.rmw_signin_help') }}</p><a href="{{ route('login') }}" class="btn btn-primary btn-block">{{ trans('lang.rmw_signin_to_book') }}</a></div>
                @else
                    <form method="POST" action="{{ route('rmw.book', $l['id']) }}" class="spd-ev-panel" id="rmw_book_form">@csrf
                        <h5>{{ trans('lang.rmw_book') }}</h5>
                        <div class="form-group mb-2">
                            @if ($dayNo !== null)<label class="mr-3"><input type="radio" name="withDriver" value="0" {{ $driver === '0' ? 'checked' : '' }}> {{ trans('lang.rmw_without_driver') }}</label>@endif
                            @if ($dayWith !== null)<label><input type="radio" name="withDriver" value="1" {{ $driver === '1' || $dayNo === null ? 'checked' : '' }}> {{ trans('lang.rmw_with_driver') }}</label>@endif
                        </div>
                        <div class="form-row">
                            <div class="col-6 mb-2"><label class="small mb-0" for="rb_date">{{ trans('lang.rmw_pickup_date') }}</label><input type="date" class="form-control" id="rb_date" name="date" min="{{ $today }}" required value="{{ $old('date', $today) }}"></div>
                            <div class="col-6 mb-2"><label class="small mb-0" for="rb_time">{{ trans('lang.rmw_pickup_time') }}</label><input type="time" class="form-control" id="rb_time" name="time" required value="{{ $old('time', '09:00') }}"></div>
                        </div>
                        <div class="form-row">
                            <div class="col-6 mb-2"><label class="small mb-0" for="rb_unit">{{ trans('lang.rmw_rent_by') }}</label>
                                <select class="form-control" id="rb_unit" name="unit"><option value="day" {{ $unit === 'day' ? 'selected' : '' }}>{{ trans('lang.rmw_by_day') }}</option>
                                    @if ($hour !== null)<option value="hour" {{ $unit === 'hour' ? 'selected' : '' }}>{{ trans('lang.rmw_by_hour') }}</option>@endif</select></div>
                            <div class="col-6 mb-2 rb-days"><label class="small mb-0" for="rb_days">{{ trans('lang.rmw_days') }}</label><input type="number" class="form-control" id="rb_days" name="days" min="1" max="{{ Shop::MAX_DAYS }}" value="{{ $old('days', 1) }}"></div>
                            <div class="col-6 mb-2 rb-hours"><label class="small mb-0" for="rb_hours">{{ trans('lang.rmw_hours') }}</label><input type="number" class="form-control" id="rb_hours" name="hours" min="{{ $hourMin }}" max="{{ Shop::MAX_HOURS }}" value="{{ max($hourMin, (int)$old('hours', $hourMin)) }}"></div>
                        </div>
                        <div class="form-group mb-2"><label class="small mb-0" for="rb_purpose">{{ trans('lang.rmw_purpose') }}</label>
                            <select class="form-control" id="rb_purpose" name="purpose" required><option value="">{{ trans('lang.rmw_choose') }}</option>
                                @foreach (Shop::PURPOSES as $pp)<option value="{{ $pp }}" {{ old('purpose') === $pp ? 'selected' : '' }}>{{ trans('lang.rmw_purpose_' . $pp) }}</option>@endforeach</select></div>
                        <div class="form-group mb-2"><label class="small mb-0" for="rb_dest">{{ trans('lang.rmw_destination') }}</label>
                            <input type="text" class="form-control" id="rb_dest" name="destination" maxlength="200" required value="{{ old('destination') }}" placeholder="{{ trans('lang.rmw_destination_help') }}"></div>
                        <div class="form-group mb-2 rb-licence"><label class="small mb-0" for="rb_licence_file">{{ trans('lang.rmw_licence') }}</label>
                            <input type="file" class="form-control" id="rb_licence_file" accept="image/*,application/pdf"><input type="hidden" name="licence" id="rb_licence" value="{{ old('licence') }}">
                            <div class="small text-muted" id="rb_licence_state">{{ old('licence') ? trans('lang.rmw_uploaded') : trans('lang.rmw_licence_help') }}</div></div>
                        @if (!empty($l['delivery']))
                            <div class="form-group mb-2"><label><input type="checkbox" name="delivery" value="1" id="rb_delivery" {{ old('delivery') ? 'checked' : '' }}> {{ trans('lang.rmw_deliver_to_me', ['fee' => $money($p['deliveryFee'] ?? 0)]) }}</label>
                                <input type="text" class="form-control rb-delivery" name="deliveryAddress" maxlength="300" value="{{ old('deliveryAddress') }}" placeholder="{{ trans('lang.rmw_delivery_address') }}"></div>
                        @endif
                        <div class="border-top pt-2 mt-2" id="rb_summary">
                            <div class="d-flex justify-content-between"><span>{{ trans('lang.rmw_rental') }}</span><strong id="rb_price">-</strong></div>
                            <div class="d-flex justify-content-between rb-delivery-line"><span>{{ trans('lang.rmw_delivery') }}</span><span id="rb_dfee">-</span></div>
                            <div class="d-flex justify-content-between rb-deposit-line"><span>{{ trans('lang.rmw_deposit') }}</span><span id="rb_deposit">-</span></div>
                            <div class="d-flex justify-content-between font-weight-bold"><span>{{ trans('lang.rmw_to_pay_now') }}</span><span id="rb_total">-</span></div>
                            <p class="small text-muted mb-2">{{ trans('lang.rmw_held_note') }}</p>
                        </div>
                        @foreach ($methods as $key => $label)
                            <label class="d-flex align-items-center border rounded px-2 py-2 mb-1"><input type="radio" class="mr-2" name="method" value="{{ $key }}" {{ old('method', array_key_first($methods)) === $key ? 'checked' : '' }}>
                                <span>{{ $label }}</span>@if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif</label>
                        @endforeach
                        <button type="submit" class="btn btn-primary btn-block mt-2" id="rb_submit">{{ !empty($l['instantBooking']) ? trans('lang.rmw_book_pay_instant') : trans('lang.rmw_book_pay') }}</button>
                        <p class="small text-muted mt-2 mb-0">{{ !empty($l['instantBooking']) ? trans('lang.rmw_instant_help') : trans('lang.rmw_request_help', ['n' => $settings['acceptMinutes']]) }}</p>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
<script>
    (function () {
        var form = document.getElementById('rmw_book_form');
        if (!form) { return; }
        var P = {!! json_encode(['dayNo' => $dayNo, 'dayWith' => $dayWith, 'hour' => $hour, 'deposit' => is_numeric($p['deposit'] ?? null) ? (float)$p['deposit'] : 0, 'deliveryFee' => is_numeric($p['deliveryFee'] ?? null) ? (float)$p['deliveryFee'] : 0]) !!};
        var T = {!! json_encode(['uploading' => trans('lang.rmw_uploading'), 'uploaded' => trans('lang.rmw_uploaded'), 'failed' => trans('lang.rmw_upload_failed'), 'type' => trans('lang.rmw_upload_type'), 'wait' => trans('lang.rmw_wait_upload'), 'none' => '-']) !!};
        var CUR = {!! json_encode($currency) !!}, DEC = {{ in_array($currency, ['XAF', 'XOF', 'GNF', 'RWF'], true) ? 0 : 2 }};
        function fmt(v) { return v.toLocaleString(undefined, { minimumFractionDigits: DEC, maximumFractionDigits: DEC }) + ' ' + CUR; }
        function val(sel) { var e = form.querySelector(sel); return e ? e.value : ''; }
        function withDriver() { var r = form.querySelector('input[name=withDriver]:checked'); return r ? r.value === '1' : false; }
        var busy = 0;
        function update() {
            var hour = val('#rb_unit') === 'hour', wd = withDriver();
            form.querySelector('.rb-days').style.display = hour ? 'none' : '';
            form.querySelector('.rb-hours').style.display = hour ? '' : 'none';
            form.querySelector('.rb-licence').style.display = wd ? 'none' : '';
            var units = parseInt(hour ? val('#rb_hours') : val('#rb_days'), 10) || 0;
            var unit = hour ? P.hour : (wd ? P.dayWith : P.dayNo);
            var price = unit ? unit * units : 0;
            var del = form.querySelector('#rb_delivery'), dfee = del && del.checked ? P.deliveryFee : 0;
            var dep = wd ? 0 : P.deposit;
            document.querySelectorAll('.rb-delivery').forEach(function (e) { e.style.display = del && del.checked ? '' : 'none'; });
            document.getElementById('rb_price').textContent = unit ? fmt(price) : T.none;
            document.getElementById('rb_dfee').textContent = fmt(dfee);
            document.getElementById('rb_deposit').textContent = fmt(dep);
            document.getElementById('rb_total').textContent = unit ? fmt(price + dfee + dep) : T.none;
        }
        form.addEventListener('change', update); form.addEventListener('input', update); update();
        /* the driving licence: Firebase Storage (a private folder of the customer), its link sent with the form */
        document.getElementById('rb_licence_file').addEventListener('change', async function () {
            var f = this.files && this.files[0], st = document.getElementById('rb_licence_state');
            this.value = '';
            if (!f) { return; }
            if (!/^(image\/|application\/pdf$)/.test(f.type) || f.size > 8 * 1024 * 1024) { st.textContent = T.type; return; }
            var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : (((window.firebase && firebase.auth().currentUser) || {}).uid || 'guest');
            busy++; st.textContent = T.uploading;
            try {
                var snap = await firebase.storage().ref('rental_private/customers/' + uid + '/licence_' + Date.now() + '_' + f.name.replace(/[^A-Za-z0-9._-]/g, '_')).put(f, { contentType: f.type });
                document.getElementById('rb_licence').value = await snap.ref.getDownloadURL();
                st.textContent = T.uploaded;
            } catch (e) { st.textContent = T.failed; }
            busy--;
        });
        form.addEventListener('submit', function (e) { if (busy > 0) { e.preventDefault(); alert(T.wait); } });
    })();
</script>
@include('layouts.nav')
