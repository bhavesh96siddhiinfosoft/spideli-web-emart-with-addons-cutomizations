@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool parcels the Quishiba way (user, 10 Dec; D24, D25): a shipping request ("Search Details"). Anyone sees it; a
     signed-in traveller with a published ride (and approved documents when Verify Publish is on) makes an offer; the sender
     sees the offers and accepts one, paying it (wallet or gateway, held by Spideli) — it becomes an accepted parcel. --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $code = strtoupper((string)($req['currency'] ?? ''));
    $money = function ($v) use ($currency, $code) { return RealEstateShop::price($v, $currency, $code); };
    $who = $people[(string)($req['senderId'] ?? '')] ?? ['firstName' => '', 'initials' => '?', 'photo' => ''];
    $ago = ($req['createdAt'] ?? null) instanceof DateTimeInterface ? (int)floor((time() - $req['createdAt']->getTimestamp()) / 86400) : null;
    $oBadge = ['pending' => 'badge-warning', 'accepted' => 'badge-success', 'declined' => 'badge-secondary', 'withdrawn' => 'badge-light'];
@endphp
<style>
    .qs-av { width: 64px; height: 64px; border-radius: 50%; background: var(--ev-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; object-fit: cover; }
    .qs-pill { background: #fcd34d; color: #3b2f00; border-radius: 20px; padding: 3px 12px; font-size: 13px; font-weight: 600; }
    .qs-type { background: #f5f6f8; border-radius: 12px; padding: 14px 16px; }
    .qs-line { border-left: 2px solid #e5e7eb; height: 22px; margin: 4px 0 4px 6px; }
</style>
<div class="siddhi-popular">
    <div class="container py-4">
        <a href="{{ url('/') . '?mode=parcel&tab=requests' }}" class="small"><i class="fa fa-arrow-left"></i> {{ trans('lang.cp_back_to_search') }}</a>
        <h3 class="font-weight-bold text-center mt-2 mb-4">{{ trans('lang.cp_request_details') }}</h3>
        @if (session('cp_ok'))<div class="alert alert-success" id="cp_ok">{{ session('cp_ok') }}</div>@endif
        @if (session('cp_error'))<div class="alert alert-danger" id="cp_error">{{ session('cp_error') }}</div>@endif
        <div class="spd-ev-panel mb-4" id="cp_request">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <span class="qs-pill">{{ $state === 'open' ? trans('lang.cp_searching') : trans('lang.cp_req_' . $state) }}</span>
                @if ($ago !== null)<span class="small text-muted">{{ $ago <= 0 ? trans('lang.cp_posted_today') : trans('lang.cp_posted_days', ['n' => $ago]) }}</span>@endif
            </div>
            <h4 class="font-weight-bold mb-3" style="white-space:pre-line">{{ $req['contents'] ?? '' }}</h4>
            <div class="d-flex align-items-center mb-3" style="gap:12px">
                @if ($who['photo'] !== '')<img src="{{ $who['photo'] }}" alt="" class="qs-av">@else<span class="qs-av">{{ $who['initials'] }}</span>@endif
                <strong style="font-size:18px">{{ $who['firstName'] }}</strong>
            </div>
            <div class="font-weight-bold"><i class="fa fa-map-marker" style="color:#22a06b"></i> {{ CarpoolShop::placeName($req['from'] ?? '') }}</div>
            <div class="qs-line"></div>
            <div class="font-weight-bold mb-3"><i class="fa fa-map-marker" style="color:#e5484d"></i> {{ CarpoolShop::placeName($req['to'] ?? '') }}</div>
            <div class="text-muted mb-3"><i class="fa fa-calendar"></i> {{ trans('lang.cp_needed_between', ['from' => CarpoolShop::display($req['dateFrom'] ?? null, 'd/m/Y'), 'to' => CarpoolShop::display($req['dateTo'] ?? null, 'd/m/Y')]) }}</div>
            <div class="qs-type d-flex justify-content-between"><span><i class="fa {{ preg_match('/^fa-[a-z0-9-]{1,40}$/', (string)($req['categoryIcon'] ?? '')) ? $req['categoryIcon'] : 'fa-cube' }}" style="color:var(--ev-accent)"></i> {{ $req['categoryTitle'] ?? '' }} ({{ CarpoolShop::qtyText($req['quantity'] ?? 0, $req['unit'] ?? 'kg', $req['bagKg'] ?? null) }})</span>
                @if (is_numeric($req['budget'] ?? null))<strong style="color:#16a34a">{{ trans('lang.cp_req_budget') }}: {{ $money($req['budget']) }}</strong>@endif</div>
        </div>

        @if ($mine)
            {{-- the sender: the offers received, accept one and pay --}}
            <div class="spd-ev-panel" id="cp_offers">
                <h5 class="font-weight-bold mb-3">{{ trans('lang.cp_offers_received') }}</h5>
                @php $pending = array_filter($offers, function ($o) { return ($o['status'] ?? '') === 'pending'; }); @endphp
                @forelse ($offers as $oid => $o)
                    @php $tw = $people[(string)($o['travellerId'] ?? '')] ?? ['firstName' => '', 'initials' => '?', 'photo' => '', 'rating' => null]; $os = array_key_exists($o['status'] ?? '', $oBadge) ? $o['status'] : 'pending'; $ride = $offerRides[$o['rideId'] ?? ''] ?? null; @endphp
                    <div class="border rounded p-3 mb-3 cp-offer" id="offer_{{ $oid }}">
                        <div class="d-flex justify-content-between flex-wrap" style="gap:10px">
                            <div><strong>{{ $tw['firstName'] }}</strong>@if (($tw['rating'] ?? null) !== null) <span class="small text-muted"><i class="fa fa-star" style="color:#f5a623"></i> {{ $tw['rating'] }}</span>@endif
                                @if ($ride)<div class="small text-muted">{{ CarpoolShop::placeName($ride['from'] ?? '') }} → {{ CarpoolShop::placeName($ride['to'] ?? '') }} · {{ CarpoolShop::display($ride['departureAt'] ?? null) }}</div>@endif
                                @if (!empty($o['note']))<div class="small" style="white-space:pre-line">{{ mb_substr((string)$o['note'], 0, 300) }}</div>@endif</div>
                            <div class="text-right"><div class="font-weight-bold" style="font-size:20px">{{ $money($o['price'] ?? null) }}</div><span class="badge {{ $oBadge[$os] }}">{{ trans('lang.cp_offer_' . $os) }}</span></div>
                        </div>
                        @if ($os === 'pending' && $state === 'open')
                            <form method="POST" action="{{ route('carpool.offers.accept', ['id' => $req['id'], 'offerId' => $oid]) }}" class="mt-2 cp-accept-form">
                                @csrf
                                <div class="d-flex flex-wrap align-items-center" style="gap:12px">
                                    @foreach ($methods as $key => $label)<label class="mb-0"><input type="radio" name="method" value="{{ $key }}" {{ $loop->first ? 'checked' : '' }}> {{ $label }}@if ($key === 'wallet') <small class="text-muted">({{ $money($balance) }})</small>@endif</label>@endforeach
                                    <button type="submit" class="btn btn-primary ml-auto">{{ trans('lang.cp_accept_pay', ['amount' => $money($o['price'] ?? null)]) }}</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-muted mb-0" id="cp_no_offers">{{ trans('lang.cp_no_offers_yet') }}</p>
                @endforelse
                <p class="small text-muted mt-2">{{ trans('lang.cp_accept_terms') }}</p>
                @if ($state === 'open')
                    <form method="POST" action="{{ route('carpool.requests.close', $req['id']) }}" onsubmit="return confirm({{ json_encode(trans('lang.cp_close_confirm')) }})" id="cp_close_form">@csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.cp_close_request') }}</button></form>
                @endif
            </div>
        @else
            {{-- a traveller: make an offer on one of their published rides (as Quishiba's "Make an Offer") --}}
            <div class="spd-ev-panel" id="cp_make_offer">
                <h5 class="font-weight-bold mb-3">{{ trans('lang.cp_make_offer') }}</h5>
                @if ($state !== 'open')
                    <p class="text-muted text-center mb-0">{{ trans('lang.cp_request_not_open') }}</p>
                @elseif (!$signedIn)
                    <p class="text-center"><a href="{{ route('login') }}" class="btn btn-primary" id="cp_login_offer">{{ trans('lang.cp_login_to_offer') }}</a></p>
                @elseif (!$canOffer)
                    <p class="text-muted text-center mb-0" id="cp_offer_verify">{{ trans('lang.cp_offer_needs_verification') }}</p>
                @elseif (!$rides)
                    <p class="text-muted text-center mb-0" id="cp_offer_no_ride">{{ trans('lang.cp_offer_publish_first') }}</p>
                @else
                    @if ($myOffer)<div class="alert alert-info" id="cp_my_offer">{{ trans('lang.cp_your_offer', ['amount' => $money($myOffer['price'] ?? null)]) }}
                        <form method="POST" action="{{ route('carpool.offers.withdraw', $myOffer['id']) }}" class="d-inline">@csrf<button type="submit" class="btn btn-link btn-sm p-0 ml-2">{{ trans('lang.cp_withdraw_offer') }}</button></form></div>@endif
                    <form method="POST" action="{{ route('carpool.offers.store', $req['id']) }}" id="cp_offer_form">
                        @csrf
                        <div class="form-row">
                            <div class="form-group col-md-6"><label for="cp_oride">{{ trans('lang.cp_offer_ride') }}</label>
                                <select class="form-control" id="cp_oride" name="rideId" required>
                                    @foreach ($rides as $rid => $rd)<option value="{{ $rid }}">{{ CarpoolShop::placeName($rd['from'] ?? '') }} → {{ CarpoolShop::placeName($rd['to'] ?? '') }} · {{ CarpoolShop::display($rd['departureAt'] ?? null) }}</option>@endforeach
                                </select></div>
                            <div class="form-group col-md-6"><label for="cp_oprice">{{ trans('lang.cp_offer_price', ['qty' => CarpoolShop::qtyText($req['quantity'] ?? 0, $req['unit'] ?? 'kg', $req['bagKg'] ?? null)]) }} ({{ $code }})</label>
                                <input type="number" class="form-control" id="cp_oprice" name="price" min="0" step="any" required value="{{ old('price') }}"></div>
                        </div>
                        <div class="form-group"><label for="cp_onote">{{ trans('lang.cp_req_note') }}</label>
                            <input type="text" class="form-control" id="cp_onote" name="note" maxlength="300" value="{{ old('note') }}"></div>
                        <button type="submit" class="btn btn-warning btn-block font-weight-bold" id="cp_offer_btn">{{ trans('lang.cp_make_offer') }}</button>
                    </form>
                @endif
            </div>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
