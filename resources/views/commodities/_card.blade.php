{{-- Commodities: one post card (the Event cards' look, events._styles). Needs $c (CommoditiesShop::card) and $currencies.
     Never the poster's name (C7); the number of people interested (C6). --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $cur = strtoupper((string)($c['currency'] ?? ''));
    $link = route('com.item', $c['id']);
    $photo = $c['photos'][0] ?? '';
    $side = in_array($c['section'] ?? '', Shop::SECTIONS, true) ? $c['section'] : 'available';
    $kind = in_array($c['kind'] ?? '', Shop::KINDS, true) ? $c['kind'] : 'product';
    $price = !empty($c['priceOnRequest']) ? trans('lang.cm_price_on_request') : (is_numeric($c['price'] ?? null) ? Shop::amount($c['price'], $cur, $currencies[$cur] ?? []) : '');
@endphp
<div class="col-lg-3 col-md-4 col-sm-6 pro-list cm-card" data-region="{{ $c['regionId'] ?? '' }}" id="card_{{ $c['id'] }}">
    <div class="spd-ev-card">
        <a href="{{ $link }}" class="spd-ev-img">
            <img alt="" src="{{ $photo }}" onerror="this.onerror=null;this.src='{{ asset('img/commodities_placeholder.png') }}'" @if ($photo === '') style="object-fit:contain;background:#fbf6ec" @endif>
            <span class="spd-ev-pill"><span class="badge badge-{{ $side === 'available' ? 'success' : 'info' }}">{{ trans('lang.cm_side_' . $side) }}</span>
                <span class="badge badge-light">{{ trans('lang.cm_kind_' . $kind) }}</span></span>
        </a>
        <div class="spd-ev-body">
            <span class="spd-ev-cat">{{ $c['code'] ?? '' }}@if ($kind === 'product' && !empty($c['productName'])) · {{ $c['productName'] }}@endif</span>
            <h6 class="spd-ev-title"><a href="{{ $link }}">{{ $c['title'] ?? '' }}</a></h6>
            @if ($kind === 'product' && is_numeric($c['quantity'] ?? null))<div class="spd-ev-meta"><i class="fa fa-cubes"></i> {{ Shop::qty($c['quantity']) }} {{ $c['unit'] ?? '' }}</div>@endif
            <div class="spd-ev-meta"><i class="fa fa-map-marker"></i> {{ $c['city'] ?? '' }}</div>
            <div class="spd-ev-meta cm-interested"><i class="fa fa-users"></i> {{ trans_choice('lang.cm_interested_count', (int)($c['interestCount'] ?? 0), ['n' => (int)($c['interestCount'] ?? 0)]) }}</div>
            <div class="spd-ev-foot">
                <span class="spd-ev-price">
                    @if ($price !== '')<small>{{ $side === 'needs' ? trans('lang.cm_target_price') : trans('lang.cm_price') }}</small><strong>{{ $price }}</strong>@if (empty($c['priceOnRequest']) && !empty($c['unit'])) <small class="d-inline">/ {{ $c['unit'] }}</small>@endif @endif
                </span>
                <a href="{{ $link }}" class="spd-ev-btn">{{ trans('lang.cm_view') }}</a>
            </div>
        </div>
    </div>
</div>
