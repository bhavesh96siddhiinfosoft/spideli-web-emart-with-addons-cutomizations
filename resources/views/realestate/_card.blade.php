{{-- Real Estate: one property card (the Event cards' look, events._styles). Needs $p, $types, $currencies. --}}
@php
    use App\Services\RealEstateShop;
    $cur = strtoupper((string)($p['currency'] ?? ''));
    $cd = $currencies[$cur] ?? [];
    $purpose = (string)($p['purpose'] ?? '');
    $photo = is_array($p['photos'] ?? null) && $p['photos'] ? (string)reset($p['photos']) : '';
    $link = route('re.property', $p['id']);
    $rent = in_array($purpose, ['rent', 'both'], true) && is_numeric($p['rent']['amount'] ?? null) ? RealEstateShop::price($p['rent']['amount'], $cd, $cur) : '';
    $sale = in_array($purpose, ['sale', 'both'], true) ? (!empty($p['sale']['onRequest']) ? trans('lang.re_price_on_request') : RealEstateShop::price($p['sale']['price'] ?? null, $cd, $cur)) : '';
    $ft = is_array($p['features'] ?? null) ? $p['features'] : [];
@endphp
<div class="col-lg-3 col-md-4 col-sm-6 pro-list re-card" data-region="{{ $p['regionId'] ?? '' }}">
    <div class="spd-ev-card">
        <a href="{{ $link }}" class="spd-ev-img">
            <img alt="" src="{{ $photo }}" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'">
            <span class="spd-ev-pill"><span class="badge badge-{{ $purpose === 'sale' ? 'dark' : ($purpose === 'rent' ? 'success' : 'info') }}">{{ in_array($purpose, RealEstateShop::PURPOSES, true) ? trans('lang.re_purpose_' . $purpose) : '' }}</span>
                @if (!empty($p['featured']))<span class="badge badge-warning">{{ trans('lang.re_featured') }}</span>@endif</span>
        </a>
        <div class="spd-ev-body">
            @if (isset($types[$p['typeId'] ?? '']))<span class="spd-ev-cat">{{ RealEstateShop::typeName($types[$p['typeId']]) }}</span>@endif
            <h6 class="spd-ev-title"><a href="{{ $link }}">{{ $p['title'] ?? '' }}</a></h6>
            <div class="spd-ev-meta"><i class="fa fa-map-marker"></i> {{ trim(($p['district'] ?? '') . (!empty($p['district']) && !empty($p['city']) ? ', ' : '') . ($p['city'] ?? '')) }}</div>
            <div class="spd-ev-meta">
                @if (!empty($ft['area']) && is_numeric($ft['area']))<i class="fa fa-arrows-alt"></i> {{ $ft['area'] }} m²&nbsp;&nbsp;@endif
                @if (!empty($ft['bedrooms']) && is_numeric($ft['bedrooms']))<i class="fa fa-bed"></i> {{ (int)$ft['bedrooms'] }}@endif
            </div>
            <div class="spd-ev-foot">
                <span class="spd-ev-price">
                    @if ($rent !== '')<small>{{ trans('lang.re_rent') }}</small><strong>{{ $rent }}</strong> <small class="d-inline">{{ trans('lang.re_per_month') }}</small>@endif
                    @if ($sale !== '')<small>{{ trans('lang.re_sale_price') }}</small><strong>{{ $sale }}</strong>@endif
                </span>
                <a href="{{ $link }}" class="spd-ev-btn">{{ trans('lang.re_view') }}</a>
            </div>
        </div>
    </div>
</div>
