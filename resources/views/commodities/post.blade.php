@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: post an offer ("Available") or a need ("Needs"), a product (the admin's list and its units) or a service
     (C2, C3). Only once the customer's Commodities documents are approved (C1). Spideli gives the code and checks the post
     before it is published (C8). Photos (products, up to 5): carpool._uploads, folder commodities_items/{uid}. --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $o = function ($k, $d = '') { return old($k, $d); };
    $side = in_array(old('section'), Shop::SECTIONS, true) ? old('section') : (in_array(request()->query('side'), Shop::SECTIONS, true) ? request()->query('side') : 'available');
    $kind = in_array(old('kind'), Shop::KINDS, true) ? old('kind') : ($products ? 'product' : 'service');
    $byCat = [];
    foreach ($products as $pid => $p) { $byCat[$p['categoryId']][$pid] = $p['name']; }
    $regionNow = old('regionId', isset($regions[$region]) ? $region : (count($regions) === 1 ? array_key_first($regions) : ''));
    $photos = array_values(array_filter((array)old('photos', []), function ($u) use ($uid) { return Shop::ownFile($u, $uid, Shop::PHOTO_FOLDER); }));
@endphp
<style>
    .cm-choice { display: flex; gap: 10px; flex-wrap: wrap; }
    .cm-choice label { flex: 1 1 200px; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; cursor: pointer; margin: 0; }
    .cm-choice input { margin-right: 8px; }
    .cm-choice label.on { border-color: var(--ev-accent); background: var(--ev-accent-soft); }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:900px">
        <a href="{{ url('/') }}" class="small">&larr; {{ trans('lang.cm_home') }}</a>
        <h3 class="font-weight-bold mt-2 mb-1">{{ trans('lang.cm_post_title') }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.cm_post_help') }}</p>
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cm_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        @if ($docState !== 'approved')
            <div class="spd-ev-panel" id="cm_post_docs">
                <h5 class="spd-ev-h">{{ trans('lang.cm_docs_title') }}</h5>
                <p class="text-muted">{{ $docState === 'pending' ? trans('lang.cm_docs_waiting') : trans('lang.cm_docs_needed') }}</p>
                <a href="{{ route('com.documents') }}" class="btn btn-primary">{{ $docState === 'pending' ? trans('lang.cm_docs_see') : trans('lang.cm_docs_send') }}</a>
            </div>
        @elseif (!$regions)
            <div class="alert alert-info">{{ trans('lang.cm_no_region') }}</div>
        @else
        <form method="POST" action="{{ route('com.post.store') }}" class="spd-ev-panel" id="cm_post_form">@csrf
            <div class="form-group">
                <label class="font-weight-bold">{{ trans('lang.cm_post_where') }}</label>
                <div class="cm-choice" id="cm_side">
                    @foreach (Shop::SECTIONS as $s)
                        <label class="{{ $side === $s ? 'on' : '' }}"><input type="radio" name="section" value="{{ $s }}" {{ $side === $s ? 'checked' : '' }}><strong>{{ trans('lang.cm_centre_' . $s) }}</strong>
                            <div class="small text-muted">{{ trans('lang.cm_post_side_' . $s) }}</div></label>
                    @endforeach
                </div>
            </div>
            <div class="form-group">
                <label class="font-weight-bold">{{ trans('lang.cm_kind') }}</label>
                <div class="cm-choice" id="cm_kind">
                    @foreach (Shop::KINDS as $k)
                        <label class="{{ $kind === $k ? 'on' : '' }}"><input type="radio" name="kind" value="{{ $k }}" {{ $kind === $k ? 'checked' : '' }} {{ $k === 'product' && !$products ? 'disabled' : '' }}><strong>{{ trans('lang.cm_kind_' . $k) }}</strong>
                            <div class="small text-muted">{{ $k === 'product' && !$products ? trans('lang.cm_no_products') : trans('lang.cm_post_kind_' . $k) }}</div></label>
                    @endforeach
                </div>
            </div>
            <div class="form-group"><label for="cp_title">{{ trans('lang.cm_title') }} <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="cp_title" name="title" maxlength="120" required value="{{ $o('title') }}" placeholder="{{ trans('lang.cm_title_ph') }}"></div>

            <div class="cm-product">
                <div class="form-row">
                    <div class="form-group col-md-6"><label for="cp_product">{{ trans('lang.cm_product') }} <span class="text-danger">*</span></label>
                        <select class="form-control" id="cp_product" name="productId"><option value="">{{ trans('lang.cm_choose') }}</option>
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
                        <input type="number" class="form-control" id="cp_price" name="price" min="0" step="any" value="{{ $o('price') }}"></div>
                    <div class="form-group col-md-6 cm-on-available"><label class="mb-2"><input type="checkbox" name="priceOnRequest" value="1" id="cp_on_request" {{ old('priceOnRequest') ? 'checked' : '' }}> {{ trans('lang.cm_price_on_request') }}</label></div>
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
                <div class="form-group col-md-4"><label for="cp_region">{{ trans('lang.cm_region') }} <span class="text-danger">*</span></label>
                    <select class="form-control" id="cp_region" name="regionId" required><option value="">{{ trans('lang.cm_choose') }}</option>
                        @foreach ($regions as $rid => $rname)<option value="{{ $rid }}" {{ $regionNow === $rid ? 'selected' : '' }}>{{ $rname }}</option>@endforeach</select></div>
                <div class="form-group col-md-4"><label for="cp_city">{{ trans('lang.cm_city') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cp_city" name="city" maxlength="60" required value="{{ $o('city') }}"></div>
                <div class="form-group col-md-4"><label for="cp_until">{{ trans('lang.cm_valid_until') }}</label>
                    <input type="date" class="form-control" id="cp_until" name="validUntil" value="{{ $o('validUntil') }}" min="{{ now('UTC')->addDay()->format('Y-m-d') }}">
                    <div class="small text-muted">{{ trans('lang.cm_valid_until_help') }}</div></div>
            </div>
            <button type="submit" class="btn btn-primary" id="cm_post_send">{{ trans('lang.cm_post_send') }}</button>
            <p class="small text-muted mt-2 mb-0">{{ trans('lang.cm_post_after') }}</p>
        </form>
        @endif
    </div>
</div>
@include('layouts.footer')
@if ($docState === 'approved' && $regions)
@include('carpool._uploads', ['uid' => $uid])
<script>
(function () {
    var UNITS = {!! json_encode(array_map(function ($p) { return $p['units']; }, $products)) !!};
    var form = document.getElementById('cm_post_form');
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
    form.addEventListener('change', function (e) { if (e.target.id === 'cp_product') { units(); } refresh(); });
    units(); refresh();
})();
</script>
@endif
@include('layouts.nav')
