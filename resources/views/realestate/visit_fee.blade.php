@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- F100: pay the visit fee of a planned visit to confirm it (Spideli wallet or the region's gateways), or send a proof of a
     payment made outside Spideli (the agency or the owner accepts it). Unpaid by the deadline, the visit is cancelled. --}}
@php
    use App\Services\RealEstateShop;
    $r = $offer['request'];
    $money = function ($v) use ($offer) { return RealEstateShop::price($v, $offer['currencyData'], $offer['currency']); };
    $tz = new DateTimeZone(config('app.timezone'));
    $fmt = function ($d) use ($tz) { return $d instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($d)->setTimezone($tz)->format('d M Y, H:i') : ''; };
    $proofOld = (string)old('proof', '');
    $proofOld = preg_match(\App\Services\RealEstateRentShop::PROOF, $proofOld) ? $proofOld : '';
    $refused = (string)($r['visitPayment']['proof']['refusedReason'] ?? '');
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <a href="{{ route('re.my-requests') }}" class="small">&larr; {{ trans('lang.re_my_requests') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.re_visit_fee_title', ['property' => $offer['property']['title'] ?? '']) }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.re_visit_at') }}: <span id="re_visit_at">{{ $fmt($offer['visitAt']) }}</span> · <span class="text-danger" id="re_visit_pay_by">{{ trans('lang.re_visit_pay_before', ['date' => $fmt($offer['payBy'])]) }}</span></p>
        @if ($error)<div class="alert alert-danger" id="re_visit_error">{{ $error }}</div>@endif
        @if ($refused !== '')<div class="alert alert-warning" id="re_visit_proof_refused">{{ trans('lang.re_visit_proof_was_refused', ['reason' => $refused]) }}</div>@endif
        <div class="row">
            <div class="col-lg-5 mb-4">
                <form method="POST" action="{{ route('re.visit.pay', $r['id']) }}" class="spd-ev-panel" id="re_visit_pay_form">@csrf
                    <h5 class="spd-ev-h">{{ trans('lang.re_visit_pay_spideli') }}</h5>
                    <div class="small text-muted">{{ trans('lang.re_visit_fee') }}</div>
                    <div class="font-weight-bold mb-3" style="font-size:24px" id="re_visit_amount">{{ $money($offer['amount']) }}</div>
                    <h6 class="font-weight-bold">{{ trans('lang.provider_sub_pay_with') }}</h6>
                    @foreach ($methods as $key => $label)
                        <label class="d-flex align-items-center border rounded p-2 mb-2" style="gap:8px;cursor:pointer">
                            <input type="radio" name="method" value="{{ $key }}" {{ array_key_first($methods) === $key ? 'checked' : '' }}>
                            <span>{{ $label }}</span>
                            @if ($key === 'wallet')<small class="ml-auto text-muted">{{ trans('lang.provider_sub_balance', ['amount' => $money($balance)]) }}</small>@endif
                        </label>
                    @endforeach
                    <button type="submit" class="btn btn-primary btn-block mt-2" id="re_visit_pay">{{ trans('lang.re_visit_pay_amount', ['amount' => $money($offer['amount'])]) }}</button>
                    <p class="small text-muted mt-2 mb-0">{{ trans('lang.re_visit_pay_help') }}</p>
                </form>
            </div>
            <div class="col-lg-7 mb-4">
                <form method="POST" action="{{ route('re.visit.proof', $r['id']) }}" class="spd-ev-panel" id="re_visit_proof_form">@csrf
                    <h5 class="spd-ev-h">{{ trans('lang.re_visit_outside_title') }}</h5>
                    <p class="small text-muted">{{ trans('lang.re_visit_outside_help') }}</p>
                    <div class="form-group"><label for="rv_file">{{ trans('lang.re_visit_proof') }} <span class="text-danger">*</span></label>
                        <input type="hidden" name="proof" id="rv_proof" value="{{ $proofOld }}">
                        <div id="rv_proof_box" class="small mb-2" @if ($proofOld === '') style="display:none" @endif><a href="{{ $proofOld }}" target="_blank" rel="noopener" id="rv_proof_link"><i class="fa fa-paperclip mr-1"></i>{{ trans('lang.re_visit_proof_open') }}</a></div>
                        <input type="file" class="form-control" id="rv_file" accept="image/jpeg,image/png,image/webp,application/pdf">
                        <div class="small text-muted mt-1">{{ trans('lang.re_rent_declare_proof_help') }}</div>
                        <div class="small mt-1" id="rv_state"></div></div>
                    <div class="form-group"><label for="rv_note">{{ trans('lang.re_visit_proof_note') }}</label>
                        <textarea class="form-control" id="rv_note" name="note" rows="2" maxlength="300" placeholder="{{ trans('lang.re_visit_proof_note_ph') }}">{{ old('note') }}</textarea></div>
                    <button type="submit" class="btn btn-outline-primary" id="re_visit_proof_send">{{ trans('lang.re_visit_proof_send') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
<script>
(function () {
    var T = {!! json_encode(['uploading' => trans('lang.re_rent_proof_uploading'), 'failed' => trans('lang.re_rent_proof_failed'), 'type' => trans('lang.re_rent_declare_proof_type'),
        'size' => trans('lang.re_rent_proof_size'), 'wait' => trans('lang.re_rent_proof_wait'), 'missing' => trans('lang.re_visit_err_proof')]) !!};
    var TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'application/pdf': 'pdf'}, busy = 0;
    var input = document.getElementById('rv_file'), hidden = document.getElementById('rv_proof'), box = document.getElementById('rv_proof_box'),
        link = document.getElementById('rv_proof_link'), state = document.getElementById('rv_state'), form = document.getElementById('re_visit_proof_form');
    if (!input || !hidden || !form) { return; }
    input.addEventListener('change', async function () {
        var f = (input.files || [])[0]; state.className = 'small mt-1'; state.textContent = '';
        if (!f) { return; }
        if (!TYPES[f.type]) { input.value = ''; state.className = 'small mt-1 text-danger'; state.textContent = T.type; return; }
        if (f.size > 8 * 1024 * 1024) { input.value = ''; state.className = 'small mt-1 text-danger'; state.textContent = T.size; return; }
        var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : (((window.firebase && firebase.auth().currentUser) || {}).uid || 'guest');
        busy++; state.className = 'small mt-1 text-muted'; state.textContent = T.uploading;
        try {
            var path = 'real_estate/visit_fee_proofs/' + uid + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 10) + '.' + TYPES[f.type];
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
