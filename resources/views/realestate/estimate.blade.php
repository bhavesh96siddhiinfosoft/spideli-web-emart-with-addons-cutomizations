@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate, the paid estimate (user, 9 Dec): describe the property, then pay the agency's price (wallet or the
     region's gateways). Spideli keeps the money until the agency answers; refused or not answered in time = refunded to
     the Spideli wallet. --}}
@php
    use App\Services\RealEstateShop;
    $a = $offer['agency'];
    $money = function ($v) use ($offer) { return RealEstateShop::price($v, $offer['currencyData'], $offer['currency']); };
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-1">{{ trans('lang.re_est_title') }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.re_est_with', ['agency' => $a['name'] ?? '']) }}</p>
        @if ($error)<div class="alert alert-danger" id="re_est_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="re_est_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('re.estimate.pay', $offer['agencyId']) }}" id="re_est_form">
            @csrf
            <div class="row">
                <div class="col-lg-7 mb-4">
                    <div class="spd-ev-panel">
                        <h5 class="spd-ev-h">{{ trans('lang.re_est_your_property') }}</h5>
                        <div class="form-group"><label for="est_type">{{ trans('lang.re_type') }} <span class="text-danger">*</span></label>
                            <select class="form-control" id="est_type" name="typeId" required>
                                <option value="">{{ trans('lang.re_est_choose_type') }}</option>
                                @foreach ($types as $tid => $t)<option value="{{ $tid }}" {{ (string)old('typeId') === (string)$tid ? 'selected' : '' }}>{{ RealEstateShop::typeName($t) }}</option>@endforeach
                            </select></div>
                        <div class="form-row">
                            <div class="form-group col-md-8"><label for="est_address">{{ trans('lang.re_est_address') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="est_address" name="address" maxlength="300" required value="{{ old('address') }}"></div>
                            <div class="form-group col-md-4"><label for="est_city">{{ trans('lang.re_est_city') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="est_city" name="city" maxlength="80" required value="{{ old('city') }}"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-4"><label for="est_area">{{ trans('lang.re_est_area') }}</label><input type="number" class="form-control" id="est_area" name="area" min="0" step="0.01" value="{{ old('area') }}"></div>
                            <div class="form-group col-4"><label for="est_land">{{ trans('lang.re_est_land_area') }}</label><input type="number" class="form-control" id="est_land" name="landArea" min="0" step="0.01" value="{{ old('landArea') }}"></div>
                            <div class="form-group col-4"><label for="est_bed">{{ trans('lang.re_bedrooms') }}</label><input type="number" class="form-control" id="est_bed" name="bedrooms" min="0" step="1" value="{{ old('bedrooms') }}"></div>
                        </div>
                        <div class="form-group mb-0"><label for="est_msg">{{ trans('lang.re_est_message') }}</label>
                            <textarea class="form-control" id="est_msg" name="message" rows="4" maxlength="1000">{{ old('message') }}</textarea></div>
                        {{-- photos (user, 9 Dec): uploaded to Storage from the browser; the links are sent with the form --}}
                        @php $estPhotos = array_values(array_filter((array)old('photos', []), function ($u) { return is_string($u) && preg_match(\App\Services\RealEstateEstimate::PHOTO, $u); })); @endphp
                        <div class="form-group mt-3 mb-0" id="re_est_photos_box"><label for="est_photo_files">{{ trans('lang.re_est_photos') }} <small class="text-muted">({{ trans('lang.re_est_photos_max', ['n' => \App\Services\RealEstateEstimate::MAX_PHOTOS]) }})</small></label>
                            <div id="est_photos" class="d-flex flex-wrap mb-2" style="gap:8px">
                                @foreach ($estPhotos as $u)<div class="re-est-photo" style="position:relative"><img src="{{ $u }}" alt="" style="width:96px;height:72px;object-fit:cover;border-radius:8px"><input type="hidden" name="photos[]" value="{{ $u }}"><button type="button" class="btn btn-sm btn-danger re-est-photo-rm" style="position:absolute;top:2px;right:2px;padding:0 6px;line-height:1.4" aria-label="{{ trans('lang.re_est_photo_remove') }}">&times;</button></div>@endforeach
                            </div>
                            <input type="file" class="form-control" id="est_photo_files" accept="image/jpeg,image/png,image/webp" multiple>
                            <div class="small text-muted mt-1">{{ trans('lang.re_est_photos_help') }}</div>
                            <div class="small mt-1" id="est_photo_state"></div></div>
                    </div>
                </div>
                <div class="col-lg-5 mb-4">
                    <div class="spd-ev-panel">
                        <div class="d-flex align-items-center mb-3">
                            @if (!empty($a['logo']))<img src="{{ $a['logo'] }}" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:10px" class="mr-2">@endif
                            <div><strong>{{ $a['name'] ?? '' }}</strong> @if (($a['isDocumentVerify'] ?? false) === true)<i class="fa fa-check-circle text-success"></i>@endif
                                <div class="small text-muted">{{ implode(', ', array_unique(array_filter([(string)($a['city'] ?? ''), $offer['regionName']], 'strlen'), SORT_STRING | SORT_FLAG_CASE)) }}</div></div>
                        </div>
                        <div class="small text-muted">{{ trans('lang.re_est_price') }}</div>
                        <div class="font-weight-bold mb-2" style="font-size:24px" id="re_est_price">{{ $money($offer['price']) }}</div>
                        <p class="small text-muted" id="re_est_terms">{{ trans('lang.re_est_terms', ['days' => $offer['days']]) }}</p>
                        <h6 class="font-weight-bold mt-3">{{ trans('lang.provider_sub_pay_with') }}</h6>
                        @foreach ($methods as $key => $label)
                            <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                                <input type="radio" name="method" value="{{ $key }}" {{ old('method', array_key_first($methods)) === $key ? 'checked' : '' }}>
                                <span>{{ $label }}</span>
                                @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                            </label>
                        @endforeach
                        <button type="submit" class="btn btn-primary btn-block mt-2" id="re_est_pay">{{ trans('lang.re_est_pay', ['amount' => $money($offer['price'])]) }}</button>
                        <a href="{{ route('re.estimate') }}" class="d-block text-center mt-2 small">{{ trans('lang.re_est_other_agency') }}</a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
@include('layouts.footer')
<script>
(function () {
    var T = {!! json_encode(['uploading' => trans('lang.re_est_photo_uploading'), 'failed' => trans('lang.re_est_photo_failed'), 'type' => trans('lang.re_est_photo_type'),
        'size' => trans('lang.re_est_photo_size'), 'max' => trans('lang.re_est_err_photos_max', ['n' => \App\Services\RealEstateEstimate::MAX_PHOTOS]), 'wait' => trans('lang.re_est_photo_wait'),
        'remove' => trans('lang.re_est_photo_remove')]) !!};
    var MAX = {{ \App\Services\RealEstateEstimate::MAX_PHOTOS }}, TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'}, busy = 0;
    var list = document.getElementById('est_photos'), input = document.getElementById('est_photo_files'), state = document.getElementById('est_photo_state');
    if (!list || !input) { return; }
    function count() { return list.querySelectorAll('.re-est-photo').length; }
    function add(url) {
        var d = document.createElement('div'); d.className = 're-est-photo'; d.style.position = 'relative';
        var img = document.createElement('img'); img.src = url; img.alt = ''; img.style.cssText = 'width:96px;height:72px;object-fit:cover;border-radius:8px';
        var h = document.createElement('input'); h.type = 'hidden'; h.name = 'photos[]'; h.value = url;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm btn-danger re-est-photo-rm'; b.style.cssText = 'position:absolute;top:2px;right:2px;padding:0 6px;line-height:1.4';
        b.setAttribute('aria-label', T.remove); b.innerHTML = '&times;';
        d.appendChild(img); d.appendChild(h); d.appendChild(b); list.appendChild(d);
    }
    list.addEventListener('click', function (e) { var b = e.target.closest('.re-est-photo-rm'); if (b) { b.parentNode.remove(); state.textContent = ''; } });
    input.addEventListener('change', async function () {
        var files = Array.prototype.slice.call(input.files || []); input.value = ''; state.className = 'small mt-1'; state.textContent = '';
        var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : (((window.firebase && firebase.auth().currentUser) || {}).uid || 'guest');
        for (var i = 0; i < files.length; i++) {
            var f = files[i];
            if (count() >= MAX) { state.className = 'small mt-1 text-danger'; state.textContent = T.max; break; }
            if (!TYPES[f.type]) { state.className = 'small mt-1 text-danger'; state.textContent = T.type; continue; }
            if (f.size > 8 * 1024 * 1024) { state.className = 'small mt-1 text-danger'; state.textContent = T.size; continue; }
            busy++; state.className = 'small mt-1 text-muted'; state.textContent = T.uploading;
            try {
                var path = 'real_estate/estimates/' + uid + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 10) + '.' + TYPES[f.type];
                var snap = await firebase.storage().ref(path).put(f, { contentType: f.type });
                add(await snap.ref.getDownloadURL());
                state.textContent = '';
            } catch (err) {
                state.className = 'small mt-1 text-danger'; state.textContent = T.failed;
            }
            busy--;
        }
    });
    var form = document.getElementById('re_est_form');
    if (form) { form.addEventListener('submit', function (e) { if (busy > 0) { e.preventDefault(); state.className = 'small mt-1 text-danger'; state.textContent = T.wait; } }); }
})();
</script>
@include('layouts.nav')
