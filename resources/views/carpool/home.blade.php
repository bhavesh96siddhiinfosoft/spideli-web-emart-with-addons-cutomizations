@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool (OF3 a, built from Poolmate): the home of a Carpool section. The search (from, to: Google places; date; seats)
     and the rides that fit (CarpoolShopController::home, CarpoolShop::search); without a search, the next rides. Publishing
     a ride: on the website too since 11 Dec (carpool._publish). --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $today = (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone'))))->format('Y-m-d');
    $isParcel = $q['mode'] === 'parcel' && $parcelOn;   // OF3 b: the "Send a parcel" tab
    $onPublish = $pane === 'publish';   // (user, 11 Dec) the Publish a ride tab open (after publishing, or ?pane=publish)
    $active = $onPublish ? 'publish' : ($isParcel ? 'parcel' : 'find');
    $kg = function ($v) { return rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.'); };
@endphp
{{-- Layout of the search (user, 9 Dec): Poolmate's web booking block (its home's hero + search card with the
     "Find a ride" / "Publish a ride" tabs), in Spideli's colours; publishing stays in the app (D5). --}}
<style>
    .cp-hero { background: linear-gradient(rgba(0,0,0,.6), rgba(0,0,0,.6)), url('{{ asset('images/carpool/hero-banner.jpg') }}') center / cover no-repeat;
        color: #fff; text-align: center; padding: 64px 16px 120px; }
    .cp-hero h1 { font-size: 36px; font-weight: 700; line-height: 1.25; margin: 0 auto 14px; max-width: 800px; color: #fff; }
    .cp-hero p { font-size: 17px; max-width: 600px; margin: 0 auto; color: #fff !important; opacity: .92; }
    .cp-card { background: #fff; border-radius: 16px; box-shadow: 0 10px 15px -3px rgba(0,0,0,.1), 0 4px 6px -2px rgba(0,0,0,.05); padding: 24px 46px 32px; margin-top: -92px; position: relative; }
    .cp-tabs { display: flex; border-bottom: 1px solid #e9ecf5; margin-bottom: 24px; }
    .cp-tab { flex: 1; background: none; border: 0; padding: 14px 16px; font-size: 15px; font-weight: 500; letter-spacing: .04em; text-transform: uppercase; color: #596780; cursor: pointer; position: relative; }
    .cp-tab.active { color: var(--ev-accent); }
    .cp-tab.active:after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ev-accent); }
    .cp-tab:focus { outline: none; }
    .cp-pane { display: none; }
    .cp-pane.active { display: block; }
    .cp-card label { display: block; font-weight: 500; color: #3d4453; margin-bottom: 12px; }
    .cp-icon { position: relative; }
    .cp-icon svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); width: 22px; height: 22px; color: #596780; pointer-events: none; }
    .cp-icon input, .cp-icon select { display: block; width: 100%; height: 52px; padding: 12px 14px 12px 46px; border: 1px solid #c3d4e9; border-radius: 6px; font-size: 15px; color: #14142b; background: #fff; }
    .cp-icon input:focus, .cp-icon select:focus { outline: none; border-color: var(--ev-accent); }
    .cp-search-btn { background: var(--ev-accent); color: #fff; border: 0; border-radius: 4px; padding: 12px 25px; font-weight: 600; margin-top: 24px; }
    .cp-search-btn:hover { opacity: .9; }
    /* "Post a shipping request": the same size as the search button, outlined (user, 10 Dec) */
    .cp-outline-btn { display: inline-block; background: #fff; color: var(--ev-accent) !important; border: 2px solid var(--ev-accent); border-radius: 4px; padding: 10px 23px; font-weight: 600; margin: 24px 0 0 10px; line-height: 1.5; vertical-align: top; }
    .cp-outline-btn:hover { background: var(--ev-accent); color: #fff !important; text-decoration: none; }
    .cp-ride { display: block; background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px; margin-bottom: 12px; color: #14142b; }
    .cp-ride:hover { border-color: var(--ev-accent); text-decoration: none; color: #14142b; }
    .cp-time { font-weight: 700; font-size: 18px; }
    .cp-route { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-weight: 600; }
    .cp-route i { color: var(--ev-accent); }
    .cp-price { font-weight: 700; font-size: 18px; color: var(--ev-accent); white-space: nowrap; }
    /* the parcel lists' tabs: the same look as the search box's tabs (.cp-tab), as links */
    .cp-list-tabs { display: flex; border-bottom: 1px solid #e9ecf5; }
    .cp-list-tab { padding: 14px 24px; font-size: 15px; font-weight: 500; letter-spacing: .04em; text-transform: uppercase; color: #596780; position: relative; }
    .cp-list-tab:hover { color: var(--ev-accent); text-decoration: none; }
    .cp-list-tab.active { color: var(--ev-accent); }
    .cp-list-tab.active:after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ev-accent); }
    .qs-card { background: #fff; border: 1px solid #e9ecf5; border-radius: 18px; padding: 18px; height: 100%; display: flex; flex-direction: column; }
    .qs-av { width: 46px; height: 46px; border-radius: 50%; background: var(--ev-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; object-fit: cover; flex: none; }
    .qs-place { display: flex; align-items: center; gap: 8px; font-weight: 600; }
    .qs-line { border-left: 2px solid #e5e7eb; height: 14px; margin: 2px 0 2px 5px; }
    .qs-offer { display: flex; justify-content: space-between; gap: 8px; padding: 6px 0; border-top: 1px dashed #eef0f3; }
    .qs-green { color: #16a34a; }
    .qs-pill { background: #fcd34d; color: #3b2f00; border-radius: 20px; padding: 3px 12px; font-size: 13px; font-weight: 600; }
    .qs-btn { background: var(--ev-accent); color: #fff !important; border-radius: 8px; padding: 6px 14px; font-weight: 600; font-size: 14px; }
    .qs-offer-btn { display: block; text-align: center; background: #facc15; color: #1f1a00 !important; border-radius: 12px; padding: 11px; font-weight: 700; margin-top: auto; }
    .qs-btn:hover, .qs-offer-btn:hover { text-decoration: none; opacity: .92; }
    @media (max-width: 768px) { .cp-hero { padding: 40px 16px 90px; } .cp-hero h1 { font-size: 26px; } .cp-card { padding: 16px; margin-top: -60px; } }
</style>
<div class="siddhi-popular">
    <section class="cp-hero">
        <h1>{{ trans('lang.cp_hero_title_1') }}<br>{{ trans('lang.cp_hero_title_2') }}</h1>
        <p>{{ trans('lang.cp_find_text') }}</p>
    </section>
    <div class="container pb-4">
        <div class="cp-card" id="cp_card">
            <div class="cp-tabs" role="tablist">
                {{-- the lists under the box belong to a mode (Next rides / Trips and Shipping requests, built by the server): switching
                     between Find a ride and Send a parcel opens that mode (user, 11 Dec); Publish a ride only switches the box --}}
                <button type="button" class="cp-tab {{ $active === 'find' ? 'active' : '' }}" data-pane="cp_pane_find" data-list="find" role="tab" @if ($isParcel) data-href="{{ url('/') }}" @endif id="cp_tab_find">{{ trans('lang.cp_find_title') }}</button>
                @if ($parcelOn)<button type="button" class="cp-tab {{ $active === 'parcel' ? 'active' : '' }}" data-pane="cp_pane_parcel" data-list="parcel" role="tab" @if (!$isParcel) data-href="{{ url('/') . '?mode=parcel' }}" @endif id="cp_tab_parcel">{{ trans('lang.cp_parcel_tab') }}</button>@endif
                <button type="button" class="cp-tab {{ $active === 'publish' ? 'active' : '' }}" data-pane="cp_pane_publish" data-list="publish" role="tab" id="cp_tab_publish">{{ trans('lang.cp_publish_tab') }}</button>
            </div>
            <div class="cp-pane {{ $active === 'find' ? 'active' : '' }}" id="cp_pane_find">
                @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
                <form method="GET" action="{{ url('/') }}" id="cpSearch">
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label for="cp_from">{{ trans('lang.cp_leaving_from') }}<span class="text-danger">*</span></label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg>
                                <input type="text" id="cp_from" name="fromName" maxlength="120" autocomplete="off" required value="{{ $q['from']['name'] ?? '' }}" placeholder="{{ trans('lang.cp_enter_from') }}">
                            </div>
                            <input type="hidden" name="fromLat" id="cp_from_lat" value="{{ $q['from']['latitude'] ?? '' }}"><input type="hidden" name="fromLng" id="cp_from_lng" value="{{ $q['from']['longitude'] ?? '' }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cp_to">{{ trans('lang.cp_going_to') }}<span class="text-danger">*</span></label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg>
                                <input type="text" id="cp_to" name="toName" maxlength="120" autocomplete="off" required value="{{ $q['to']['name'] ?? '' }}" placeholder="{{ trans('lang.cp_enter_to') }}">
                            </div>
                            <input type="hidden" name="toLat" id="cp_to_lat" value="{{ $q['to']['latitude'] ?? '' }}"><input type="hidden" name="toLng" id="cp_to_lng" value="{{ $q['to']['longitude'] ?? '' }}">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label for="cp_date">{{ trans('lang.cp_date') }}</label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg><input type="date" name="date" id="cp_date" min="{{ $today }}" value="{{ $q['date'] }}"></div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cp_seats_q">{{ trans('lang.cp_seats') }}</label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                <select name="seats" id="cp_seats_q">
                                    @for ($s = 1; $s <= CarpoolShop::MAX_SEATS; $s++)<option value="{{ $s }}" {{ $q['seats'] === $s ? 'selected' : '' }}>{{ trans('lang.cp_seat_n', ['n' => $s]) }}</option>@endfor
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="small text-danger" id="cp_place_error" style="display:none">{{ trans('lang.cp_choose_place') }}</div>
                    <button type="submit" class="cp-search-btn" id="cp_search_btn">{{ trans('lang.cp_search_rides') }}</button>
                </form>
            </div>
            @if ($parcelOn)
            {{-- OF3 b (user, 9 Dec): a traveller going the parcel's way, with enough kg free --}}
            <div class="cp-pane {{ $active === 'parcel' ? 'active' : '' }}" id="cp_pane_parcel">
                <form method="GET" action="{{ url('/') }}" id="cpParcelSearch">
                    <input type="hidden" name="mode" value="parcel">
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label for="cp_pfrom">{{ trans('lang.cp_parcel_from') }}<span class="text-danger">*</span></label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg><input type="text" id="cp_pfrom" name="fromName" maxlength="120" autocomplete="off" required value="{{ $isParcel ? ($q['from']['name'] ?? '') : '' }}" placeholder="{{ trans('lang.cp_enter_from') }}"></div>
                            <input type="hidden" name="fromLat" id="cp_pfrom_lat" value="{{ $isParcel ? ($q['from']['latitude'] ?? '') : '' }}"><input type="hidden" name="fromLng" id="cp_pfrom_lng" value="{{ $isParcel ? ($q['from']['longitude'] ?? '') : '' }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cp_pto">{{ trans('lang.cp_parcel_to') }}<span class="text-danger">*</span></label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="10" r="3"/><path d="M12 21.7C17.3 17 20 13 20 10a8 8 0 1 0-16 0c0 3 2.7 6.9 8 11.7z"/></svg><input type="text" id="cp_pto" name="toName" maxlength="120" autocomplete="off" required value="{{ $isParcel ? ($q['to']['name'] ?? '') : '' }}" placeholder="{{ trans('lang.cp_enter_to') }}"></div>
                            <input type="hidden" name="toLat" id="cp_pto_lat" value="{{ $isParcel ? ($q['to']['latitude'] ?? '') : '' }}"><input type="hidden" name="toLng" id="cp_pto_lng" value="{{ $isParcel ? ($q['to']['longitude'] ?? '') : '' }}">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label for="cp_pdate">{{ trans('lang.cp_date') }}</label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg><input type="date" name="date" id="cp_pdate" min="{{ $today }}" value="{{ $isParcel ? $q['date'] : '' }}"></div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="cp_ptype">{{ trans('lang.cp_parcel_item_type') }}</label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg><select name="type" id="cp_ptype">
                                <option value="">{{ trans('lang.cp_any_type') }}</option>
                                @foreach ($categories as $cid => $ct)<option value="{{ $cid }}" {{ $q['categoryId'] === $cid ? 'selected' : '' }}>{{ $ct }}</option>@endforeach
                            </select></div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="cp_pqty">{{ trans('lang.cp_quantity') }}</label>
                            <div class="cp-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg><input type="number" name="qty" id="cp_pqty" min="0.1" max="500" step="0.1" value="{{ $q['quantity'] !== null ? $kg($q['quantity']) : '' }}"></div>
                        </div>
                    </div>
                    <div class="small text-danger cp-place-error" style="display:none">{{ trans('lang.cp_choose_place') }}</div>
                    <button type="submit" class="cp-search-btn" id="cp_parcel_search_btn">{{ trans('lang.cp_find_traveller') }}</button>
                    <a href="{{ route('carpool.requests.new') }}" class="cp-outline-btn" id="cp_post_request"><i class="fa fa-plus mr-1"></i> {{ trans('lang.cp_post_request') }}</a>
                </form>
            </div>
            @endif
            <div class="cp-pane {{ $active === 'publish' ? 'active' : '' }}" id="cp_pane_publish">
                @include('carpool._publish')
            </div>
        </div>

        {{-- one results section per tab (user, 11 Dec): Find a ride = today's and upcoming rides; Send a parcel = Trips / Shipping
             requests; Publish a ride = My published rides. The tab script shows the active tab's section. --}}
        <div class="cp-list" data-list="publish" style="{{ $active === 'publish' ? '' : 'display:none' }}">@include('carpool._my_rides')</div>
        @if ($isParcel)
        <div class="cp-list" data-list="parcel" style="{{ $active === 'parcel' ? '' : 'display:none' }}">
        {{-- the Quishiba way (user, 10 Dec): Trips (rides with their item types) and Shipping requests --}}
        @php $pq = function (array $set) use ($q) { return url('/') . '?' . http_build_query(array_filter(array_merge(['mode' => 'parcel', 'fromName' => $q['from']['name'] ?? null, 'fromLat' => $q['from']['latitude'] ?? null,
            'fromLng' => $q['from']['longitude'] ?? null, 'toName' => $q['to']['name'] ?? null, 'toLat' => $q['to']['latitude'] ?? null, 'toLng' => $q['to']['longitude'] ?? null,
            'date' => $q['date'] ?: null, 'type' => $q['categoryId'] ?: null, 'qty' => $q['quantity']], $set), function ($v) { return $v !== null && $v !== ''; })); }; @endphp
        {{-- Spideli's own tabs, as the search box's (user, 10 Dec: not Quishiba's pill tabs and title) --}}
        <div class="cp-list-tabs mt-5 mb-4" role="tablist">
            <a href="{{ $pq(['tab' => null]) }}" class="cp-list-tab {{ $q['tab'] === 'trips' ? 'active' : '' }}" id="qs_tab_trips" role="tab"><i class="fa fa-car mr-2"></i>{{ trans('lang.cp_tab_trips') }}</a>
            <a href="{{ $pq(['tab' => 'requests']) }}" class="cp-list-tab {{ $q['tab'] === 'requests' ? 'active' : '' }}" id="qs_tab_requests" role="tab"><i class="fa fa-cube mr-2"></i>{{ trans('lang.cp_tab_requests') }}</a>
        </div>
        @if ($q['tab'] === 'trips')
        <div class="row" id="cp_results">
            @forelse ($results as $r)
                @php
                    $ride = $r['ride'];
                    $pts = CarpoolShop::points($ride);
                    $code = strtoupper((string)($ride['currency'] ?? ''));
                    $who = $people[(string)($ride['driverId'] ?? '')] ?? ['firstName' => '', 'initials' => '?', 'photo' => '', 'rating' => null];
                    $days = (int)floor((strtotime(CarpoolShop::display($ride['departureAt'], 'Y-m-d')) - strtotime(date('Y-m-d'))) / 86400);
                @endphp
                <div class="col-lg-4 col-md-6 mb-4">
                    <div class="qs-card cp-parcel-ride">
                        <div class="d-flex align-items-center mb-3" style="gap:10px">
                            @if ($who['photo'] !== '')<img src="{{ $who['photo'] }}" alt="" class="qs-av">@else<span class="qs-av">{{ $who['initials'] }}</span>@endif
                            <div><strong>{{ $who['firstName'] }}</strong>@if ($who['rating'] !== null) <span class="small text-muted"><i class="fa fa-star" style="color:#f5a623"></i> {{ $who['rating'] }}</span>@endif</div>
                        </div>
                        <div class="qs-place"><i class="fa fa-map-marker" style="color:#22a06b"></i> {{ $pts[$r['pickup']]['name'] }} <span class="small text-muted ml-auto">{{ CarpoolShop::display($ride['departureAt'], 'd/m/Y H:i') }}</span></div>
                        <div class="qs-line"></div>
                        <div class="qs-place mb-3"><i class="fa fa-map-marker" style="color:#e5484d"></i> {{ $pts[$r['dropoff']]['name'] }}</div>
                        @foreach ($r['offers'] as $o)
                            <div class="qs-offer"><span><i class="fa {{ $o['icon'] }}" style="color:var(--ev-accent)"></i> {{ $o['title'] }}</span>
                                <span class="text-right"><strong class="qs-green">{{ RealEstateShop::price($o['price'], $currencies[$code] ?? [], $code) }}/{{ trans('lang.cp_per_' . $o['unit']) }}</strong>
                                <span class="small text-muted d-block">{{ trans('lang.cp_left', ['qty' => CarpoolShop::qtyText($o['free'], $o['unit'], $o['bagKg'])]) }}</span></span></div>
                        @endforeach
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <span class="small {{ $days <= 1 ? 'text-danger' : 'text-muted' }}">{{ $days <= 0 ? trans('lang.cp_leaves_today') : ($days === 1 ? trans('lang.cp_leaves_tomorrow') : trans('lang.cp_leaves_in', ['n' => $days])) }}</span>
                            <a href="{{ route('carpool.ride', ['id' => $r['id'], 'mode' => 'parcel', 'from' => $r['pickup'], 'to' => $r['dropoff'], 'type' => $q['categoryId'] ?: null, 'qty' => $q['quantity']]) }}" class="qs-btn">{{ trans('lang.cp_see_details') }}</a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_none">{{ $searched ? trans('lang.cp_no_traveller_found') : trans('lang.cp_no_traveller_yet') }}</div></div>
            @endforelse
        </div>
        @else
        <div class="row" id="cp_requests">
            {{-- 6 cards, then "View more" loads 6 more (user, 10 Dec, as on Quishiba); only the visitor's region when it is known --}}
            @forelse ($requests as $rid => $rq)
                @include('carpool._request_card', ['rid' => $rid, 'rq' => $rq, 'people' => $people, 'currencies' => $currencies])
            @empty
                <div class="col-12"><div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_no_requests">{{ trans('lang.cp_no_requests_yet') }}</div></div>
            @endforelse
        </div>
        @if ($requestsMore)
            <div class="text-center mb-5"><button type="button" class="cp-outline-btn" style="margin:0" id="cp_requests_more" data-url="{{ route('carpool.requests.more') }}" data-offset="{{ count($requests) }}">
                <i class="fa fa-angle-down mr-1"></i> {{ trans('lang.cp_view_more') }}</button></div>
        @endif
        @endif
        </div>
        @else
        <div class="cp-list" data-list="find" style="{{ $active === 'find' ? '' : 'display:none' }}">
        @php
            // (user, 11 Dec) before a search: today's rides, then the upcoming ones; after a search: "{n} rides found"
            $groups = $searched ? ['found' => $results] : ['today' => array_filter($results, function ($r) use ($today) { return CarpoolShop::display($r['ride']['departureAt'] ?? null, 'Y-m-d') === $today; }),
                'upcoming' => array_filter($results, function ($r) use ($today) { return CarpoolShop::display($r['ride']['departureAt'] ?? null, 'Y-m-d') !== $today; })];
        @endphp
        @foreach ($groups as $g => $list)
        @if ($g === 'found' || $list)
        <h5 class="font-weight-bold mt-5 mb-3" id="cp_results_title_{{ $g }}">{{ $g === 'found' ? trans('lang.cp_rides_found', ['n' => count($results)]) : trans('lang.cp_rides_' . $g) }}</h5>
        @endif
        <div class="cp-results" id="cp_results_{{ $g }}">
            @foreach ($list as $r)
                @php
                    $ride = $r['ride'];
                    $pts = CarpoolShop::points($ride);
                    $code = strtoupper((string)($ride['currency'] ?? ''));
                    $url = route('carpool.ride', ['id' => $r['id'], 'from' => $r['pickup'], 'to' => $r['dropoff'], 'seats' => $q['seats']]);
                @endphp
                <a href="{{ $url }}" class="cp-ride">
                    <div class="d-flex justify-content-between align-items-start" style="gap:12px">
                        <div>
                            <div class="cp-time">{{ CarpoolShop::display($ride['departureAt'], 'H:i') }} <small class="text-muted font-weight-normal">{{ CarpoolShop::display($ride['departureAt'], 'D d M Y') }}</small></div>
                            <div class="cp-route mt-1">{{ $pts[$r['pickup']]['name'] }} <i class="fa fa-long-arrow-right"></i> {{ $pts[$r['dropoff']]['name'] }}</div>
                            <div class="small text-muted mt-1">
                                @if ($r['pickup'] > 0 || $r['dropoff'] < count($pts) - 1){{ trans('lang.cp_on_ride', ['from' => $pts[0]['name'], 'to' => $pts[count($pts) - 1]['name']]) }} · @endif
                                {{ trans('lang.cp_free_seats', ['n' => CarpoolShop::freeSeats($ride)]) }}
                                @if (!empty($ride['vehicle']['makeName'])) · {{ trim(($ride['vehicle']['makeName'] ?? '') . ' ' . ($ride['vehicle']['modelName'] ?? '')) }}@endif
                                @if (!empty($ride['womenOnly'])) · <span class="badge badge-pill" style="background:#fde7f0;color:#b0175b">{{ trans('lang.cp_women_only_badge') }}</span>@endif
                            </div>
                        </div>
                        <div class="text-right"><div class="cp-price">{{ RealEstateShop::price($r['seatPrice'], $currencies[$code] ?? [], $code) }}</div><div class="small text-muted">{{ trans('lang.cp_per_seat') }}</div></div>
                    </div>
                </a>
            @endforeach
        </div>
        @endforeach
        @if (!$results)
            <h5 class="font-weight-bold mt-5 mb-3" id="cp_results_title">{{ $searched ? trans('lang.cp_rides_found', ['n' => 0]) : trans('lang.cp_rides_upcoming') }}</h5>
            <div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_none">{{ $searched ? trans('lang.cp_none_found') : trans('lang.cp_none_yet') }}</div>
        @endif
        </div>
        @endif
    </div>
</div>
@include('layouts.footer')
<script>
/* "View more" shipping requests: the next cards from the server, appended; the button goes when there are no more */
(function () {
    var btn = document.getElementById('cp_requests_more');
    if (!btn) { return; }
    btn.addEventListener('click', function () {
        btn.disabled = true;
        fetch(btn.getAttribute('data-url') + '?offset=' + encodeURIComponent(btn.getAttribute('data-offset')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                document.getElementById('cp_requests').insertAdjacentHTML('beforeend', d.html || '');
                if (d.next === null || d.next === undefined) { btn.parentNode.removeChild(btn); } else { btn.setAttribute('data-offset', d.next); btn.disabled = false; }
            })
            .catch(function () { btn.disabled = false; });
    });
})();
</script>
<script>
(function () {
    /* Google places (loaded by the footer): the chosen place's name and coordinates; typing again clears them. */
    var pairs = [['cp_from', 'cp_from_lat', 'cp_from_lng'], ['cp_to', 'cp_to_lat', 'cp_to_lng'], ['cp_pfrom', 'cp_pfrom_lat', 'cp_pfrom_lng'], ['cp_pto', 'cp_pto_lat', 'cp_pto_lng']];
    pairs.forEach(function (p) {
        var input = document.getElementById(p[0]);
        if (input) { input.addEventListener('input', function () { document.getElementById(p[1]).value = ''; document.getElementById(p[2]).value = ''; }); }
    });
    var tries = 0;
    var timer = setInterval(function () {
        tries++;
        if (!(window.google && google.maps && google.maps.places)) { if (tries > 60) { clearInterval(timer); } return; }
        clearInterval(timer);
        pairs.forEach(function (p) {
            var input = document.getElementById(p[0]);
            if (!input) { return; }
            var ac = new google.maps.places.Autocomplete(input);
            ac.addListener('place_changed', function () {
                var place = ac.getPlace();
                if (!place || !place.geometry || !place.geometry.location) { return; }
                input.value = place.name || place.formatted_address || input.value;
                document.getElementById(p[1]).value = place.geometry.location.lat();
                document.getElementById(p[2]).value = place.geometry.location.lng();
            });
        });
    }, 500);
    document.querySelectorAll('.cp-tab').forEach(function (t) {   // the two tabs, as Poolmate's
        t.addEventListener('click', function () {
            document.querySelectorAll('.cp-tab').forEach(function (x) { x.classList.toggle('active', x === t); });
            document.querySelectorAll('.cp-pane').forEach(function (p) { p.classList.toggle('active', p.id === t.getAttribute('data-pane')); });
            if (t.getAttribute('data-href')) { window.location.href = t.getAttribute('data-href'); return; }   // the other mode's lists
            document.querySelectorAll('.cp-list').forEach(function (l) { l.style.display = l.getAttribute('data-list') === t.getAttribute('data-list') ? '' : 'none'; });
        });
    });
    [['cpSearch', pairs.slice(0, 2), 'cp_place_error'], ['cpParcelSearch', pairs.slice(2), null]].forEach(function (f) {
        var form = document.getElementById(f[0]);
        if (!form) { return; }
        form.addEventListener('submit', function (e) {
            var bad = f[1].some(function (p) { var i = document.getElementById(p[0]); return i && i.value.trim() !== '' && document.getElementById(p[1]).value === ''; });
            var msg = f[2] ? document.getElementById(f[2]) : form.querySelector('.cp-place-error');
            if (msg) { msg.style.display = bad ? '' : 'none'; }
            if (bad) { e.preventDefault(); }
        });
    });
})();
</script>
@include('layouts.nav')
