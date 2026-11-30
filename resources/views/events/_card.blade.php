{{-- F5: one event card (as the website's service / store cards). Needs $e, $currencies. --}}
@php
    $state = \App\Services\EventShop::availability($e);
    $cur = strtoupper((string)($e['currency'] ?? ''));
    $price = $e['fromPrice'] ?? null;
    $priceText = $price === null ? '' : (isset($currencies[$cur]) ? formatCurrency($price, $currencies[$cur]) : number_format((float)$price, \App\Services\EventShop::decimals($cur)) . ' ' . $cur);
@endphp
<div class="col-md-3 pro-list event-card" data-region="{{ $e['regionId'] ?? '' }}">
    <div class="list-card">
        <div class="list-card-image">
            <div class="member-plan position-relative">@include('events._pill', ['state' => $state])</div>
            <a href="{{ route('events.show', $e['id']) }}"><img alt="" src="{{ $e['image'] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'" class="img-fluid item-img w-100" style="height:180px;object-fit:cover"></a>
        </div>
        <div class="py-2 position-relative">
            <div class="list-card-body">
                <h6 class="mb-1 popul-title"><a href="{{ route('events.show', $e['id']) }}" class="text-black">{{ $e['title'] ?? '' }}</a></h6>
                <h6 class="mb-1"><span class="fa fa-calendar mr-1"></span>{{ \App\Services\EventShop::localDate($e['startAt'] ?? null, $e['timezone'] ?? null, 'd M Y, H:i') }}</h6>
                <h6 class="mb-1"><span class="fa fa-map-marker mr-1"></span>{{ $e['venueName'] ?? '' }}</h6>
                @if ($priceText !== '')<span class="pro-price">{{ trans('lang.event_from') }} {{ $priceText }}</span>@endif
            </div>
        </div>
    </div>
</div>
