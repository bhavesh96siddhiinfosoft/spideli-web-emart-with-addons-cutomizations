@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Travel: the home of a Travel section (client's answers 22 Dec), laid out like the other section homes: the top banners,
     the search (from, to, date; the cities of the companies' routes in the customer's region), then that day's departures with
     the company, the times, the classes, their price and the seats left. Rendered by the server (TravelShopController::home). --}}
@php
    use App\Services\TravelShop as Shop;
    $money = function ($v, $cur) use ($currencies) { $cur = strtoupper((string)$cur); return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
@endphp
<style>
    .tr-search { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 18px; margin-top: 24px; }
    .tr-search .form-control, .tr-search .btn { height: 44px; }
    .tr-dep { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px 18px; margin-bottom: 12px; }
    .tr-dep .time { font-size: 22px; font-weight: 700; }
    .tr-dep .line { color: #6b7280; font-size: 13px; }
    .tr-dep .cls { display: inline-block; background: #f3f4f6; border-radius: 10px; padding: 4px 10px; margin: 4px 6px 0 0; font-size: 13px; }
    .tr-dep .cls.full { opacity: .5; text-decoration: line-through; }
    .tr-logo { width: 44px; height: 44px; border-radius: 10px; object-fit: cover; background: #f3f4f6; }
    .tr-route-chip { display: inline-block; background: var(--ev-accent-soft); color: var(--ev-accent); border-radius: 20px; padding: 4px 12px; margin: 0 6px 8px 0; font-size: 13px; font-weight: 600; }
</style>
<div class="siddhi-home-page travel-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $bn)
                        @php $link = \App\Services\EventShop::bannerLink($bn); @endphp
                        <div class="banner-item tr-banner" data-regions="{{ implode(',', (array)($bn['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $bn['web_banner'] ?? ($bn['photo'] ?? '') }}" onerror="this.onerror=null;this.src='{{ $bn['photo'] ?? '' }}'" alt=""></a></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
    <div class="ecommerce-content multi-vendore-content section-content">
        <div class="container pb-5">
            @if ($error)<div class="alert alert-danger mt-4">{{ $error }}</div>@endif
            @if (session('trw_error'))<div class="alert alert-danger mt-4" id="trw_error">{{ session('trw_error') }}</div>@endif
            <form method="GET" action="{{ url('/') }}" class="tr-search" id="trSearch">
                <h4 class="font-weight-bold mb-1">{{ trans('lang.trw_search_title') }}</h4>
                <p class="small text-muted mb-3">{{ trans('lang.trw_search_help') }}@if ($region) <span class="badge badge-light ml-1" id="trw_region_note"><i class="fa fa-map-marker"></i> {{ $region['name'] }}</span>@endif</p>
                <div class="form-row">
                    <div class="col-md-4 mb-2">
                        <select name="from" class="form-control" id="trw_from" aria-label="{{ trans('lang.trw_from') }}">
                            <option value="">{{ trans('lang.trw_from') }}</option>
                            @foreach ($from as $c)<option value="{{ $c }}" {{ Shop::same($f['from'], $c) ? 'selected' : '' }}>{{ $c }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-2">
                        <select name="to" class="form-control" id="trw_to" aria-label="{{ trans('lang.trw_to') }}">
                            <option value="">{{ trans('lang.trw_to') }}</option>
                            @foreach ($to as $c)<option value="{{ $c }}" {{ Shop::same($f['to'], $c) ? 'selected' : '' }}>{{ $c }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2"><input type="date" name="date" class="form-control" value="{{ $f['date'] }}" min="{{ $today }}" aria-label="{{ trans('lang.trw_date') }}"></div>
                    <div class="col-md-1 mb-2"><button type="submit" class="btn btn-primary btn-block" aria-label="{{ trans('lang.trw_search') }}"><i class="feather-search"></i></button></div>
                </div>
            </form>
            <section class="mt-4" id="trw_results">
                @if (!$searched)
                    @if ($pairs)
                        <h5 class="font-weight-bold mb-3">{{ trans('lang.trw_routes_title') }}</h5>
                        <div id="trw_routes">
                            @foreach ($pairs as $a => $bs)
                                @foreach ($bs as $bcity)<a class="tr-route-chip" href="{{ url('/') . '?' . http_build_query(['from' => $a, 'to' => $bcity, 'date' => $f['date']]) }}">{{ $a }} → {{ $bcity }}</a>@endforeach
                            @endforeach
                        </div>
                    @else
                        <p class="text-muted text-center py-5" id="trw_no_routes">{{ trans('lang.trw_no_routes') }}</p>
                    @endif
                @else
                    <h5 class="font-weight-bold mb-3">{{ $f['from'] ?: trans('lang.trw_anywhere') }} → {{ $f['to'] ?: trans('lang.trw_anywhere') }} · {{ \DateTimeImmutable::createFromFormat('!Y-m-d', $f['date'])->format('D d M Y') }}</h5>
                    @forelse ($rows as $id => $d)
                        <div class="tr-dep d-flex flex-wrap align-items-center" style="gap:16px">
                            <div style="min-width:120px"><div class="time">{{ $d['time'] ?? '' }}</div><div class="line">{{ Shop::arrival($d) ? trans('lang.trw_arrives', ['time' => Shop::arrival($d)]) : '' }}</div></div>
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center" style="gap:10px">
                                    @if (!empty($d['company']['logo']))<img class="tr-logo" src="{{ $d['company']['logo'] }}" alt="">@endif
                                    <div><strong>{{ $d['company']['name'] ?? '' }}</strong><div class="line">{{ Shop::place($d['from'] ?? []) }} → {{ Shop::place($d['to'] ?? []) }}{{ Shop::duration($d['durationMin'] ?? 0) ? ' · ' . Shop::duration($d['durationMin']) : '' }}</div></div>
                                </div>
                                <div>@foreach ((array)($d['classes'] ?? []) as $c)<span class="cls {{ ($d['left'][$c['key']] ?? 0) < 1 ? 'full' : '' }}">{{ $c['name'] ?? '' }} · <strong>{{ $money($c['price'] ?? 0, $d['currency'] ?? '') }}</strong> · {{ trans('lang.trw_n_left', ['n' => $d['left'][$c['key']] ?? 0]) }}</span>@endforeach</div>
                            </div>
                            <a href="{{ route('trw.departure', $id) }}" class="btn btn-primary">{{ trans('lang.trw_choose') }}</a>
                        </div>
                    @empty
                        <div class="text-center py-5" id="trw_none"><p class="text-muted mb-0">{{ trans('lang.trw_none') }}</p></div>
                    @endforelse
                @endif
            </section>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(document).ready(async function () {
        try {
            var region = typeof getActiveRegionId === 'function' ? await getActiveRegionId() : '';
            if (region) {
                $('.tr-banner').each(function () { var rs = String($(this).data('regions') || ''); if (rs !== '' && rs.split(',').indexOf(region) < 0) { $(this).remove(); } });
            }
        } catch (e) {
            console.log('travel region', e);
        }
        if ($.fn.slick && $('#top_banner .banner-item').length) { $('#top_banner').slick({ slidesToShow: 1, arrows: true }); }
    });
</script>
