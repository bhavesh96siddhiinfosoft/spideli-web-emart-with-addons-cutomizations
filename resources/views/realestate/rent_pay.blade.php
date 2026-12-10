@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE5: pay a due / late rent (Spideli wallet or the region's gateways; split at once between Spideli, the
     agency and the owner), or declare it paid outside Spideli with a proof (the agency or the owner confirms it). --}}
@php
    use App\Services\RealEstateShop;
    $r = $offer['rent']; $l = $offer['lease'];
    $money = function ($v) use ($offer) { return RealEstateShop::price($v, $offer['currencyData'], $offer['currency']); };
    $due = \App\Services\RealEstateRentShop::dueText($r, $l);
    $proofOld = (string)old('proof', '');
    $proofOld = preg_match(\App\Services\RealEstateRentShop::PROOF, $proofOld) ? $proofOld : '';
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <a href="{{ route('re.rentals.show', $l['id']) }}" class="small">&larr; {{ $l['propertyTitle'] ?? '' }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.re_rent_pay_title', ['period' => $r['period'] ?? '']) }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.re_rent_due_on', ['date' => $due]) }}@if (($r['status'] ?? '') === 'late') · <span class="text-danger">{{ trans('lang.re_rent_st_late') }}</span>@endif</p>
        @if ($error)<div class="alert alert-danger" id="re_rent_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="re_rent_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        @if (!empty($r['rejectReason']) && is_string($r['rejectReason']))<div class="alert alert-warning" id="re_rent_rejected">{{ trans('lang.re_rent_rejected', ['reason' => $r['rejectReason']]) }}</div>@endif
        <div class="row">
            <div class="col-lg-5 mb-4">
                <form method="POST" action="{{ route('re.rent.pay', $r['id']) }}" class="spd-ev-panel" id="re_rent_pay_form">@csrf
                    <h5 class="spd-ev-h">{{ trans('lang.re_rent_pay_spideli') }}</h5>
                    <div class="small text-muted">{{ trans('lang.re_rent_amount') }}</div>
                    <div class="font-weight-bold mb-3" style="font-size:24px" id="re_rent_amount">{{ $money($offer['amount']) }}</div>
                    <h6 class="font-weight-bold">{{ trans('lang.provider_sub_pay_with') }}</h6>
                    @foreach ($methods as $key => $label)
                        <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                            <input type="radio" name="method" value="{{ $key }}" {{ array_key_first($methods) === $key ? 'checked' : '' }}>
                            <span>{{ $label }}</span>
                            @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                        </label>
                    @endforeach
                    <button type="submit" class="btn btn-primary btn-block mt-2" id="re_rent_pay">{{ trans('lang.re_rent_pay_amount', ['amount' => $money($offer['amount'])]) }}</button>
                    <p class="small text-muted mt-2 mb-0">{{ trans('lang.re_rent_pay_help') }}</p>
                </form>
            </div>
            <div class="col-lg-7 mb-4">
                <form method="POST" action="{{ route('re.rent.declare', $r['id']) }}" class="spd-ev-panel" id="re_rent_declare_form">@csrf
                    <h5 class="spd-ev-h">{{ trans('lang.re_rent_declare_title') }}</h5>
                    <p class="small text-muted">{{ trans('lang.re_rent_declare_help') }}</p>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label for="rd_method">{{ trans('lang.re_rent_declare_method') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="rd_method" name="method" maxlength="60" required placeholder="{{ trans('lang.re_rent_declare_method_ph') }}" value="{{ old('method') }}"></div>
                        <div class="form-group col-md-6"><label for="rd_date">{{ trans('lang.re_rent_declare_date') }} <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="rd_date" name="paidOn" required max="{{ now(config('app.timezone'))->format('Y-m-d') }}" value="{{ old('paidOn') }}"></div>
                    </div>
                    <div class="form-group"><label for="rd_ref">{{ trans('lang.re_rent_declare_ref') }}</label>
                        <input type="text" class="form-control" id="rd_ref" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
                    <div class="form-group"><label for="rd_file">{{ trans('lang.re_rent_declare_proof') }} <span class="text-danger">*</span></label>
                        <input type="hidden" name="proof" id="rd_proof" value="{{ $proofOld }}">
                        <div id="rd_proof_box" class="small mb-2" @if ($proofOld === '') style="display:none" @endif><a href="{{ $proofOld }}" target="_blank" rel="noopener" id="rd_proof_link"><i class="fa fa-paperclip mr-1"></i>{{ trans('lang.re_rent_declare_proof_ok') }}</a></div>
                        <input type="file" class="form-control" id="rd_file" accept="image/jpeg,image/png,image/webp,application/pdf">
                        <div class="small text-muted mt-1">{{ trans('lang.re_rent_declare_proof_help') }}</div>
                        <div class="small mt-1" id="rd_state"></div></div>
                    <div class="form-group"><label for="rd_note">{{ trans('lang.re_rent_declare_note') }}</label>
                        <textarea class="form-control" id="rd_note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
                    <button type="submit" class="btn btn-outline-primary" id="re_rent_declare">{{ trans('lang.re_rent_declare_send') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
<script>
(function () {
    var T = {!! json_encode(['uploading' => trans('lang.re_rent_proof_uploading'), 'failed' => trans('lang.re_rent_proof_failed'), 'type' => trans('lang.re_rent_declare_proof_type'),
        'size' => trans('lang.re_rent_proof_size'), 'wait' => trans('lang.re_rent_proof_wait'), 'missing' => trans('lang.re_rent_err_proof')]) !!};
    var TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'application/pdf': 'pdf'}, busy = 0;
    var input = document.getElementById('rd_file'), hidden = document.getElementById('rd_proof'), box = document.getElementById('rd_proof_box'),
        link = document.getElementById('rd_proof_link'), state = document.getElementById('rd_state'), form = document.getElementById('re_rent_declare_form');
    if (!input || !hidden || !form) { return; }
    input.addEventListener('change', async function () {
        var f = (input.files || [])[0]; state.className = 'small mt-1'; state.textContent = '';
        if (!f) { return; }
        if (!TYPES[f.type]) { input.value = ''; state.className = 'small mt-1 text-danger'; state.textContent = T.type; return; }
        if (f.size > 8 * 1024 * 1024) { input.value = ''; state.className = 'small mt-1 text-danger'; state.textContent = T.size; return; }
        var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : (((window.firebase && firebase.auth().currentUser) || {}).uid || 'guest');
        busy++; state.className = 'small mt-1 text-muted'; state.textContent = T.uploading;
        try {
            var path = 'real_estate/rent_proofs/' + uid + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 10) + '.' + TYPES[f.type];
            var snap = await firebase.storage().ref(path).put(f, { contentType: f.type });
            var url = await snap.ref.getDownloadURL();
            hidden.value = url; link.href = url; box.style.display = ''; state.textContent = '';
        } catch (err) {
            state.className = 'small mt-1 text-danger'; state.textContent = T.failed;
        }
        busy--; input.value = '';
    });
    form.addEventListener('submit', function (e) {
        if (busy > 0) { e.preventDefault(); state.className = 'small mt-1 text-danger'; state.textContent = T.wait; return; }
        if (!hidden.value) { e.preventDefault(); state.className = 'small mt-1 text-danger'; state.textContent = T.missing; }
    });
})();
</script>
@include('layouts.nav')
