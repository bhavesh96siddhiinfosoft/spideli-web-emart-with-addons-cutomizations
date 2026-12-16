@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: post an offer ("Available") or a need ("Needs"), a product (the admin's list and its units) or a service
     (C2, C3), or edit one's own post (user, 16 Dec; $item set: its section, kind and region stay; ?extend=1 proposes a new
     "Valid until" date). Only once the customer's Commodities documents are approved (C1). The region is the account's, shown
     and not chosen (user, 16 Dec). The product list is a Select2 (searchable). Spideli gives the code and checks the post before
     it is published (C8). Photos (products, up to 5): carpool._uploads, folder commodities_items/{uid}. --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $editing = $item !== null;
    $o = function ($k, $d = '') use ($item) { return old($k, $item[$k] ?? $d); };
    $side = $editing ? ($item['section'] ?? 'available') : (in_array(old('section'), Shop::SECTIONS, true) ? old('section') : (in_array(request()->query('side'), Shop::SECTIONS, true) ? request()->query('side') : 'available'));
    $kind = $editing ? ($item['kind'] ?? 'product') : (in_array(old('kind'), Shop::KINDS, true) ? old('kind') : ($products ? 'product' : 'service'));
    if ($editing && $kind === 'product' && !empty($item['productId']) && !isset($products[$item['productId']])) {   // its product since switched off: still shown
        $products[$item['productId']] = ['name' => (string)($item['productName'] ?? ''), 'categoryId' => '_', 'units' => array_values(array_filter([(string)($item['unit'] ?? '')]))];
        $cats['_'] = trans('lang.cm_other');
    }
    $byCat = [];
    foreach ($products as $pid => $p) { $byCat[$p['categoryId']][$pid] = $p['name']; }
    $photos = array_values(array_filter((array)old('photos', $item['photos'] ?? []), function ($u) use ($uid, $editing) { return Shop::ownFile($u, $uid, Shop::PHOTO_FOLDER) || ($editing && is_string($u) && preg_match('#^https://#', $u)); }));
    $untilNow = ($item['validUntil'] ?? null) instanceof DateTimeInterface ? $item['validUntil']->format('Y-m-d') : '';
    $untilDefault = $editing && $extend ? now('UTC')->addDays($days ?? 30)->format('Y-m-d') : $untilNow;
    $price = old('price', isset($item['price']) && is_numeric($item['price']) ? $item['price'] + 0 : '');
    $st = $editing ? Shop::state($item) : null;
@endphp
<style>
    .cm-choice { display: flex; gap: 10px; flex-wrap: wrap; }
    .cm-choice label { flex: 1 1 200px; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; cursor: pointer; margin: 0; }
    .cm-choice input { margin-right: 8px; }
    .cm-choice label.on { border-color: var(--ev-accent); background: var(--ev-accent-soft); }
    .cm-choice.locked label { cursor: default; }
    .cm-choice.locked label:not(.on) { display: none; }
    /* the theme (public/css/style.css) pins every .select2.select2-container (position absolute, top 3px, width auto): undone here */
    .cm-select2 .select2.select2-container { position: relative !important; left: 0 !important; top: 0 !important; bottom: auto !important; width: 100% !important; }
    .cm-select2 .select2-container .select2-selection__rendered { max-width: none !important; }
    .cm-select2 .select2-container .select2-selection--single { height: calc(1.5em + .75rem + 2px); border: 1px solid #ced4da; border-radius: .25rem; }
    .cm-select2 .select2-container .select2-selection--single .select2-selection__rendered { line-height: calc(1.5em + .75rem); padding-left: .75rem; }
    .cm-select2 .select2-container .select2-selection--single .select2-selection__arrow { height: calc(1.5em + .75rem); }
    #cp_until.cm-extend { border-color: var(--ev-accent); box-shadow: 0 0 0 .15rem var(--ev-accent-soft); }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:900px">
        <a href="{{ $editing ? route('com.mine') : url('/') }}" class="small">&larr; {{ $editing ? trans('lang.cm_my') : trans('lang.cm_home') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ $editing ? trans('lang.cm_edit_title', ['code' => $item['code'] ?? '']) : trans('lang.cm_post_title') }}</h3>
        <p class="text-muted mb-4">{{ $editing ? trans('lang.cm_edit_help') : trans('lang.cm_post_help') }}</p>
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cm_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        @if ($editing && $extend)<div class="alert alert-info" id="cm_extend_note">{{ trans('lang.cm_extend_help', ['days' => $days ?? 30]) }}</div>@endif
        @if ($editing && $st === 'refused' && !empty($item['refusedReason']))<div class="alert alert-warning" id="cm_refused_note">{{ trans('lang.cm_refused_because', ['reason' => $item['refusedReason']]) }} {{ trans('lang.cm_refused_fix') }}</div>@endif
        @if ($docState !== 'approved')
            <div class="spd-ev-panel" id="cm_post_docs">
                <h5 class="spd-ev-h">{{ trans('lang.cm_docs_title') }}</h5>
                <p class="text-muted">{{ $docState === 'pending' ? trans('lang.cm_docs_waiting') : trans('lang.cm_docs_needed') }}</p>
                <a href="{{ route('com.documents') }}" class="btn btn-primary">{{ $docState === 'pending' ? trans('lang.cm_docs_see') : trans('lang.cm_docs_send') }}</a>
            </div>
        @elseif (!$region)
            <div class="alert alert-info" id="cm_no_region">{{ trans('lang.cm_no_user_region') }}</div>
        @else
        <form method="POST" action="{{ $editing ? route('com.update', $item['id']) : route('com.post.store') }}" class="spd-ev-panel" id="cm_post_form">@csrf
            <div class="form-group">
                <label class="font-weight-bold">{{ trans('lang.cm_post_where') }}</label>
                <div class="cm-choice {{ $editing ? 'locked' : '' }}" id="cm_side">
                    @foreach (Shop::SECTIONS as $s)
                        <label class="{{ $side === $s ? 'on' : '' }}"><input type="radio" name="section" value="{{ $s }}" {{ $side === $s ? 'checked' : '' }} {{ $editing ? 'disabled' : '' }}><strong>{{ trans('lang.cm_centre_' . $s) }}</strong>
                            <div class="small text-muted">{{ trans('lang.cm_post_side_' . $s) }}</div></label>
                    @endforeach
                </div>
            </div>
            <div class="form-group">
                <label class="font-weight-bold">{{ trans('lang.cm_kind') }}</label>
                <div class="cm-choice {{ $editing ? 'locked' : '' }}" id="cm_kind">
                    @foreach (Shop::KINDS as $k)
                        <label class="{{ $kind === $k ? 'on' : '' }}"><input type="radio" name="kind" value="{{ $k }}" {{ $kind === $k ? 'checked' : '' }} {{ ($k === 'product' && !$products) || $editing ? 'disabled' : '' }}><strong>{{ trans('lang.cm_kind_' . $k) }}</strong>
                            <div class="small text-muted">{{ $k === 'product' && !$products ? trans('lang.cm_no_products') : trans('lang.cm_post_kind_' . $k) }}</div></label>
                    @endforeach
                </div>
            </div>
            <div class="form-group"><label for="cp_title">{{ trans('lang.cm_title') }} <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="cp_title" name="title" maxlength="120" required value="{{ $o('title') }}" placeholder="{{ trans('lang.cm_title_ph') }}"></div>

            <div class="cm-product">
                <div class="form-row">
                    <div class="form-group col-md-6 cm-select2"><label for="cp_product">{{ trans('lang.cm_product') }} <span class="text-danger">*</span></label>
                        <select class="form-control" id="cp_product" name="productId" data-placeholder="{{ trans('lang.cm_choose') }}"><option value="">{{ trans('lang.cm_choose') }}</option>
                            @foreach ($cats as $cid => $cname)@if (!empty($byCat[$cid]))<optgroup label="{{ $cname }}">@foreach ($byCat[$cid] as $pid => $pname)<option value="{{ $pid }}" {{ $o('productId') === $pid ? 'selected' : '' }}>{{ $pname }}</option>@endforeach</optgroup>@endif @endforeach
                        </select></div>
                    <div class="form-group col-md-3 col-6"><label for="cp_qty">{{ trans('lang.cm_quantity') }} <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="cp_qty" name="quantity" min="0" step="any" value="{{ $o('quantity') }}"></div>
                    <div class="form-group col-md-3 col-6"><label for="cp_unit">{{ trans('lang.cm_unit') }} <span class="text-danger">*</span></label>
                        <select class="form-control" id="cp_unit" name="unit" data-old="{{ $o('unit') }}"><option value="">-</option></select></div>
                </div>
                <div class="form-group"><label for="cp_quality">{{ trans('lang.cm_quality') }}</label>
                    <input type="text" class="form-control" id="cp_quality" name="quality" maxlength="120" value="{{ $o('quality') }}" placeholder="{{ trans('lang.cm_quality_ph') }}"></div>
                <div class="form-row align-items-end">
                    <div class="form-group col-md-6"><label for="cp_price"><span class="cm-on-available">{{ trans('lang.cm_price_unit') }} <span class="text-danger">*</span></span><span class="cm-on-needs">{{ trans('lang.cm_target_price_unit') }}</span></label>
                        <input type="number" class="form-control" id="cp_price" name="price" min="0" step="any" value="{{ $price }}"></div>
                    <div class="form-group col-md-6 cm-on-available"><label class="mb-2"><input type="checkbox" name="priceOnRequest" value="1" id="cp_on_request" {{ old('_token') ? (old('priceOnRequest') ? 'checked' : '') : (!empty($item['priceOnRequest']) ? 'checked' : '') }}> {{ trans('lang.cm_price_on_request') }}</label></div>
                </div>
                <div class="form-group">
                    <label class="d-block">{{ trans('lang.cm_photos') }}</label>
                    <div class="cpu-box" data-folder="{{ Shop::PHOTO_FOLDER }}" data-name="photos[]" data-max="{{ Shop::PHOTOS }}" data-prefix="item">
                        <div class="cpu-drop"><input type="file" accept="image/jpeg,image/png,image/webp" multiple aria-label="{{ trans('lang.cm_photos') }}">
                            <i class="fa fa-cloud-upload"></i><span>{{ trans('lang.cm_upload_click') }}</span><span class="cpu-hint">{{ trans('lang.cm_photos_hint', ['n' => Shop::PHOTOS]) }}</span></div>
                        <div class="cpu-previews">@foreach ($photos as $u)<div class="cpu-preview"><img src="{{ $u }}" alt=""><input type="hidden" name="photos[]" value="{{ $u }}"><button type="button" class="cpu-rm">&times;</button></div>@endforeach</div>
                        <div class="cpu-state"></div>
                    </div>
                </div>
            </div>

            <div class="cm-service">
                <div class="form-group"><label for="cp_looking"><span class="cm-on-available">{{ trans('lang.cm_offered') }}</span><span class="cm-on-needs">{{ trans('lang.cm_looking_for') }}</span> <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="cp_looking" name="lookingFor" rows="3" maxlength="1000">{{ $o('lookingFor') }}</textarea></div>
            </div>

            <div class="form-group"><label for="cp_desc">{{ trans('lang.cm_description') }} <span class="text-danger cm-service-only">*</span></label>
                <textarea class="form-control" id="cp_desc" name="description" rows="4" maxlength="2000">{{ $o('description') }}</textarea></div>
            <div class="form-row">
                <div class="form-group col-md-4"><label for="cp_region">{{ trans('lang.cm_region') }}</label>
                    <input type="text" class="form-control" id="cp_region" value="{{ $region['name'] }}" disabled>
                    <div class="small text-muted">{{ trans('lang.cm_region_from_account') }}</div></div>
                <div class="form-group col-md-4"><label for="cp_city">{{ trans('lang.cm_city') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cp_city" name="city" maxlength="60" required value="{{ $o('city') }}"></div>
                <div class="form-group col-md-4"><label for="cp_until">{{ trans('lang.cm_valid_until') }}</label>
                    <input type="date" class="form-control {{ $editing && $extend ? 'cm-extend' : '' }}" id="cp_until" name="validUntil" value="{{ old('validUntil', $untilDefault) }}" min="{{ now('UTC')->addDay()->format('Y-m-d') }}" max="{{ now('UTC')->addDays(365)->format('Y-m-d') }}">
                    <div class="small text-muted">{{ trans('lang.cm_valid_until_help') }}</div></div>
            </div>
            <button type="submit" class="btn btn-primary" id="cm_post_send">{{ $editing ? trans('lang.cm_save_changes') : trans('lang.cm_post_send') }}</button>
            @if ($editing)<a href="{{ route('com.mine') }}" class="btn btn-link">{{ trans('lang.cm_cancel') }}</a>@endif
            <p class="small text-muted mt-2 mb-0">{{ $editing ? trans('lang.cm_edit_after') : trans('lang.cm_post_after') }}</p>
        </form>
        @endif
    </div>
</div>
@include('layouts.footer')
@if ($docState === 'approved' && $region)
@include('carpool._uploads', ['uid' => $uid])
<script>
(function () {
    var UNITS = {!! json_encode(array_map(function ($p) { return $p['units']; }, $products)) !!};
    var $form = $('#cm_post_form'), form = $form[0];
    if (!form) { return; }
    function val(name) { var x = form.querySelector('input[name="' + name + '"]:checked'); return x ? x.value : ''; }
    function show(sel, on) { form.querySelectorAll(sel).forEach(function (el) { el.style.display = on ? '' : 'none'; }); }
    function units() {
        var sel = document.getElementById('cp_unit'), list = UNITS[document.getElementById('cp_product').value] || [], keep = sel.value || sel.getAttribute('data-old');
        sel.innerHTML = '<option value="">-</option>';
        list.forEach(function (u) { var o = document.createElement('option'); o.value = u; o.textContent = u; if (u === keep) { o.selected = true; } sel.appendChild(o); });
        if (list.length === 1) { sel.value = list[0]; }
    }
    function refresh() {
        var side = val('section'), kind = val('kind');
        show('.cm-product', kind === 'product'); show('.cm-service', kind === 'service'); show('.cm-service-only', kind === 'service');
        show('.cm-on-available', side === 'available'); show('.cm-on-needs', side === 'needs');
        form.querySelectorAll('.cm-choice label').forEach(function (l) { l.classList.toggle('on', l.querySelector('input').checked); });
        var onReq = document.getElementById('cp_on_request'), price = document.getElementById('cp_price');
        if (price) { price.disabled = side === 'available' && onReq && onReq.checked; }
    }
    /* jQuery events: Select2 sends its "change" through jQuery */
    $form.on('change', function (e) { if (e.target.id === 'cp_product') { units(); } refresh(); });
    if ($.fn.select2) {
        $('#cp_product').select2({ width: '100%', placeholder: $('#cp_product').data('placeholder') });
    }
    units(); refresh();
    @if ($editing && $extend) document.getElementById('cp_until').focus(); @endif
})();
</script>
@endif
@include('layouts.nav')
