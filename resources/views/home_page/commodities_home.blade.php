@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: the home of a Commodities section (client's answers 16 Dec), laid out like the Real Estate home: the top
     banners, the two centres "Available" (what people have) and "Needs" (what people look for), the search (kind, product,
     words), the published posts of the customer's region (the account's, else the header's: filtered on the server, user
     16 Dec). Rendered by the server (CommoditiesShopController::home). --}}
@php
    $q = function (array $set) use ($f) {
        $params = array_filter(array_merge(['side' => $f['side'], 'kind' => $f['kind'], 'product' => $f['product'], 'q' => $f['q']], $set), function ($v) { return $v !== null && $v !== ''; });
        return url('/') . ($params ? '?' . http_build_query($params) : '') . '#cm_posts';
    };
    $byCat = [];
    foreach ($products as $pid => $p) { $byCat[$p['categoryId']][$pid] = $p['name']; }
@endphp
<style>
    .cm-search { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px; margin-top: 24px; }
    .cm-search .form-control, .cm-search .btn { height: 42px; }
    .cm-tabs a { display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; border-radius: 22px; margin: 0 6px 10px 0; background: #f3f4f6; color: #14142b; font-weight: 600; font-size: 14px; }
    .cm-tabs a.active { background: var(--ev-accent); color: #fff; }
    .cm-tabs a .n { background: rgba(0,0,0,.08); border-radius: 12px; padding: 0 8px; font-size: 12px; }
    .cm-tabs a.active .n { background: rgba(255,255,255,.25); }
    .cm-box { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; gap: 10px; }
</style>
<div class="siddhi-home-page commodities-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $b)
                        @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                        <div class="banner-item cm-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $b['web_banner'] ?? ($b['photo'] ?? '') }}" onerror="this.onerror=null;this.src='{{ $b['photo'] ?? '' }}'" alt=""></a></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="ecommerce-content multi-vendore-content section-content">
        <div class="container">
            @if ($error)<div class="alert alert-danger mt-4">{{ $error }}</div>@endif
            @if (session('cm_error'))<div class="alert alert-danger mt-4" id="cm_error">{{ session('cm_error') }}</div>@endif
            {{-- post an offer or a need (C1: once the Commodities documents are approved); only for a signed-in customer (user, 16 Dec) --}}
            @auth
            <div class="d-flex flex-wrap align-items-center justify-content-between mt-4 p-3 cm-box" id="cm_post_box">
                <div><strong>{{ trans('lang.cm_post_title') }}</strong><div class="small text-muted">{{ trans('lang.cm_post_teaser') }}</div>
                    @if ($docState === 'pending')<div class="small text-warning mt-1" id="cm_doc_pending">{{ trans('lang.cm_docs_waiting') }}</div>
                    @elseif ($docState === 'none')<div class="small text-muted mt-1" id="cm_doc_none">{{ trans('lang.cm_docs_needed_short') }} <a href="{{ route('com.documents') }}">{{ trans('lang.cm_docs_send') }}</a></div>@endif</div>
                <div class="d-flex flex-wrap" style="gap:8px">
                    <a href="{{ route('com.post') }}" class="btn btn-primary" id="cm_post_btn"><i class="fa fa-plus mr-1"></i> {{ trans('lang.cm_post_button') }}</a>
                    <a href="{{ route('com.mine') }}" class="btn btn-outline-primary" id="cm_mine_btn">{{ trans('lang.cm_my') }}</a>
                </div>
            </div>
            @endauth
            {{-- the two centres and the search --}}
            <form method="GET" action="{{ url('/') }}" class="cm-search" id="cmSearch">
                <div class="cm-tabs">
                    @foreach (\App\Services\CommoditiesShop::SECTIONS as $s)
                        <a href="{{ $q(['side' => $s]) }}" class="{{ $f['side'] === $s ? 'active' : '' }}" id="tab_{{ $s }}"><i class="fa fa-{{ $s === 'available' ? 'cubes' : 'search' }}"></i> {{ trans('lang.cm_centre_' . $s) }} <span class="n">{{ $counts[$s] ?? 0 }}</span></a>
                    @endforeach
                </div>
                <p class="small text-muted mb-2">{{ trans('lang.cm_centre_' . $f['side'] . '_help') }}@if ($region) <span class="badge badge-light ml-1" id="cm_region_note"><i class="fa fa-map-marker"></i> {{ trans('lang.cm_in_region', ['region' => $region['name']]) }}</span>@endif</p>
                <input type="hidden" name="side" value="{{ $f['side'] }}">
                <div class="form-row">
                    <div class="col-md-3 mb-2">
                        <select name="kind" class="form-control" aria-label="{{ trans('lang.cm_kind') }}">
                            <option value="">{{ trans('lang.cm_any_kind') }}</option>
                            @foreach (\App\Services\CommoditiesShop::KINDS as $k)<option value="{{ $k }}" {{ $f['kind'] === $k ? 'selected' : '' }}>{{ trans('lang.cm_kind_' . $k) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <select name="product" class="form-control" aria-label="{{ trans('lang.cm_product') }}">
                            <option value="">{{ trans('lang.cm_any_product') }}</option>
                            @foreach ($cats as $cid => $cname)@if (!empty($byCat[$cid]))<optgroup label="{{ $cname }}">@foreach ($byCat[$cid] as $pid => $pname)<option value="{{ $pid }}" {{ $f['product'] === $pid ? 'selected' : '' }}>{{ $pname }}</option>@endforeach</optgroup>@endif @endforeach
                        </select>
                    </div>
                    <div class="col-md-5 mb-2"><input type="text" name="q" value="{{ $f['q'] }}" maxlength="60" class="form-control" placeholder="{{ trans('lang.cm_search_ph') }}"></div>
                    <div class="col-md-1 mb-2"><button type="submit" class="btn btn-primary btn-block" aria-label="{{ trans('lang.cm_search') }}"><i class="feather-search"></i></button></div>
                </div>
            </form>
        </div>

        <section class="all-stores-section" id="cm_posts">
            <div class="container">
                <div class="title d-flex align-items-center flex-wrap">
                    <h5 class="mr-3">{{ $filtered ? trans('lang.cm_results') : trans('lang.cm_centre_' . $f['side']) }}</h5>
                    @if ($filtered)<span class="see-all ml-auto"><a href="{{ $q(['kind' => null, 'product' => null, 'q' => null]) }}">{{ trans('lang.cm_clear') }}</a></span>@endif
                </div>
                <div class="row spd-ev-grid" id="cm_list">
                    @foreach ($items as $c)@include('commodities._card', ['c' => $c])@endforeach
                </div>
                <div class="text-center py-5" id="cm_none" style="{{ $items ? 'display:none' : '' }}">
                    <img src="{{ asset('img/commodities_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                    <p class="text-muted mt-3 mb-0">{{ trans('lang.cm_none') }}</p>
                </div>
            </div>
        </section>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(document).ready(async function () {
        /* the posts come filtered by the customer's region from the server (user, 16 Dec); the banners as on the other homes */
        try {
            var region = typeof getActiveRegionId === 'function' ? await getActiveRegionId() : '';
            if (region) {
                $('.cm-banner').each(function () { var rs = String($(this).data('regions') || ''); if (rs !== '' && rs.split(',').indexOf(region) < 0) { $(this).remove(); } });
            }
        } catch (e) {
            console.log('commodities region', e);
        }
        if (!$('#cm_list .cm-card').length) { $('#cm_none').show(); }
        if ($.fn.slick && $('#top_banner .banner-item').length) { $('#top_banner').slick({ slidesToShow: 1, arrows: true }); }
    });
</script>
