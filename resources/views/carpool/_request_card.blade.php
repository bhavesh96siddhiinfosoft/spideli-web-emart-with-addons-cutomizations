{{-- A shipping request card (Quishiba's "Shipping requests"), on the Carpool home and in "View more" (user, 10 Dec).
     Needs $rid, $rq, $people (CarpoolShop::peopleOf) and $currencies. --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $who = $people[(string)($rq['senderId'] ?? '')] ?? ['firstName' => '', 'initials' => '?', 'photo' => ''];
    $code = strtoupper((string)($rq['currency'] ?? ''));
    $ago = ($rq['createdAt'] ?? null) instanceof DateTimeInterface ? (int)floor((time() - $rq['createdAt']->getTimestamp()) / 86400) : null;
@endphp
<div class="col-lg-4 col-md-6 mb-4">
    <div class="qs-card cp-request-card" id="rq_{{ $rid }}">
        <div class="d-flex align-items-center mb-2" style="gap:10px">
            @if ($who['photo'] !== '')<img src="{{ $who['photo'] }}" alt="" class="qs-av">@else<span class="qs-av">{{ $who['initials'] }}</span>@endif
            <strong>{{ $who['firstName'] }}</strong>
        </div>
        {{-- (user, 11 Dec) no "Search" badge; the title opens the request, as "Make an offer" --}}
        <a href="{{ route('carpool.requests.show', $rid) }}" class="d-block font-weight-bold mb-2 cp-request-title" style="font-size:17px;color:inherit">{{ mb_strimwidth((string)($rq['contents'] ?? ''), 0, 70, '…') }}</a>
        <div class="qs-place"><i class="fa fa-map-marker" style="color:#22a06b"></i> {{ CarpoolShop::placeName($rq['from'] ?? '') }}</div>
        <div class="qs-line"></div>
        <div class="qs-place mb-2"><i class="fa fa-map-marker" style="color:#e5484d"></i> {{ CarpoolShop::placeName($rq['to'] ?? '') }}</div>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span><i class="fa {{ preg_match('/^fa-[a-z0-9-]{1,40}$/', (string)($rq['categoryIcon'] ?? '')) ? $rq['categoryIcon'] : 'fa-cube' }}" style="color:#e0a800"></i> {{ $rq['categoryTitle'] ?? '' }} ({{ CarpoolShop::qtyText($rq['quantity'] ?? 0, $rq['unit'] ?? 'kg', $rq['bagKg'] ?? null) }})</span>
            @if (is_numeric($rq['budget'] ?? null))<strong class="qs-green">{{ RealEstateShop::price($rq['budget'], $currencies[$code] ?? [], $code) }}</strong>@endif
        </div>
        <div class="small text-muted"><i class="fa fa-calendar"></i> {{ trans('lang.cp_needed_between', ['from' => CarpoolShop::display($rq['dateFrom'] ?? null, 'd/m/Y'), 'to' => CarpoolShop::display($rq['dateTo'] ?? null, 'd/m/Y')]) }}</div>
        @if ($ago !== null)<div class="small text-muted text-center mt-1">{{ $ago <= 0 ? trans('lang.cp_posted_today') : trans('lang.cp_posted_days', ['n' => $ago]) }}</div>@endif
        <a href="{{ route('carpool.requests.show', $rid) }}" class="qs-offer-btn mt-3"><i class="fa fa-eye"></i> {{ trans('lang.cp_make_offer') }}</a>
    </div>
</div>
