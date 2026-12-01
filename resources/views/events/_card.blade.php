{{-- F5: one event card. Needs $e, $currencies. --}}
@php
    $state = \App\Services\EventShop::availability($e);
    $cur = strtoupper((string)($e['currency'] ?? ''));
    $price = $e['fromPrice'] ?? null;
    $priceText = $price === null ? '' : (isset($currencies[$cur]) ? formatCurrency($price, $currencies[$cur]) : number_format((float)$price, \App\Services\EventShop::decimals($cur)) . ' ' . $cur);
    $tz = $e['timezone'] ?? null;
    $link = route('events.show', $e['id']);
@endphp
<div class="col-lg-3 col-md-4 col-sm-6 pro-list event-card" data-region="{{ $e['regionId'] ?? '' }}">
    <div class="spd-ev-card">
        <a href="{{ $link }}" class="spd-ev-img">
            <img alt="" src="{{ $e['image'] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'">
            <span class="spd-ev-pill">@include('events._pill', ['state' => $state])</span>
            <span class="spd-ev-date"><span class="d">{{ \App\Services\EventShop::localDate($e['startAt'] ?? null, $tz, 'd') }}</span><span class="m">{{ \App\Services\EventShop::localDate($e['startAt'] ?? null, $tz, 'M') }}</span></span>
        </a>
        <div class="spd-ev-body">
            @if (!empty($e['categoryName']))<span class="spd-ev-cat">{{ $e['categoryName'] }}</span>@endif
            <h6 class="spd-ev-title"><a href="{{ $link }}">{{ $e['title'] ?? '' }}</a></h6>
            <div class="spd-ev-meta"><i class="fa fa-clock-o"></i> {{ \App\Services\EventShop::localDate($e['startAt'] ?? null, $tz, 'D d M, H:i') }}</div>
            <div class="spd-ev-meta"><i class="fa fa-map-marker"></i> {{ $e['venueName'] ?? '' }}</div>
            <div class="spd-ev-foot">
                <span class="spd-ev-price">@if ($priceText !== '')<small>{{ trans('lang.event_from') }}</small><strong>{{ $priceText }}</strong>@endif</span>
                <a href="{{ $link }}" class="spd-ev-btn">{{ in_array($state, ['available', 'almost_sold_out'], true) ? trans('lang.event_book') : trans('lang.event_details') }}</a>
            </div>
        </div>
    </div>
</div>
