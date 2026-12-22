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
    /* the route cards use the Event / Real Estate card (events._styles: spd-ev-card); user, 22 Dec */
    .tr-card .spd-ev-title { font-size: 16px; }
    .tr-card .spd-ev-title .tr-arrow { color: #9ca3af; font-weight: 400; margin: 0 4px; }
    .tr-card .tr-stops { font-size: 12px; color: #6b7280; line-height: 1.45; margin-bottom: 6px; }
    .tr-card .tr-stops i { width: 14px; text-align: center; }
    .tr-card .tr-times { margin: 2px 0 8px; }
    .tr-card .tr-times span { display: inline-block; background: #f3f4f6; border-radius: 10px; padding: 2px 8px; margin: 0 4px 4px 0; font-size: 12px; font-weight: 600; }
    .tr-card .tr-co-logo { width: 22px; height: 22px; border-radius: 6px; object-fit: cover; margin-right: 6px; vertical-align: middle; }
    /* Select2 boxes at the height of the date and the button. public/css/style.css makes every .select2-container absolute,
       width auto !important and its text 107px wide (for the phone picker); undone here, as .search and .vehicle-selection do */
    .tr-search .select2.select2-container { position: relative; left: auto; top: auto; width: 100% !important; }
    .tr-search .select2-container--default .select2-selection--single .select2-selection__rendered { max-width: 100%; }
    .tr-search .select2-container .select2-selection--single .select2-selection__clear { margin-right: 18px; }
    .tr-search .select2-container .select2-selection--single { height: 44px; border: 1px solid #ced4da; border-radius: .25rem; }
    .tr-search .select2-container .select2-selection--single .select2-selection__rendered { line-height: 42px; padding-left: 12px; }
    .tr-search .select2-container .select2-selection--single .select2-selection__arrow { height: 42px; }
    .tr-select-stops { display: block; font-size: 12px; opacity: .75; }
    .tr-search .select2-dropdown { border: 1px solid #e5e7eb !important; border-radius: 10px; box-shadow: 0 10px 24px rgba(20, 20, 43, .10); overflow: hidden; }
    .tr-search .select2-search--dropdown .select2-search__field { border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 8px; }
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
                        {{-- Select2 with search (user, 22 Dec): the cities come from trw.places as the customer types; all of them are
                             also written here so the box works when the script cannot run --}}
                        <select name="from" class="form-control tr-select" id="trw_from" data-side="from" data-placeholder="{{ trans('lang.trw_from') }}" aria-label="{{ trans('lang.trw_from') }}">
                            <option value="">{{ trans('lang.trw_from') }}</option>
                            @foreach ($from as $c)<option value="{{ $c }}" {{ Shop::same($f['from'], $c) ? 'selected' : '' }}>{{ $c }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 mb-2">
                        <select name="to" class="form-control tr-select" id="trw_to" data-side="to" data-placeholder="{{ trans('lang.trw_to') }}" aria-label="{{ trans('lang.trw_to') }}">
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
                    @if ($cards)
                        <h5 class="font-weight-bold mb-3">{{ trans('lang.trw_routes_title') }}</h5>
                        <div class="row spd-ev-grid" id="trw_routes">
                            @foreach ($cards as $rid => $c)
                                @php
                                    $link = url('/') . '?' . http_build_query(['from' => $c['fromCity'], 'to' => $c['toCity'], 'date' => $f['date']]);
                                    $logo = (string)($c['company']['logo'] ?? '');
                                    $min = (int)$c['durationMin'];
                                @endphp
                                <div class="col-lg-3 col-md-4 col-sm-6 pro-list tr-card" data-route="{{ $rid }}">
                                    <div class="spd-ev-card">
                                        <a href="{{ $link }}" class="spd-ev-img">
                                            <img alt="" src="{{ $logo !== '' ? $logo : asset('img/travel_placeholder.png') }}" onerror="this.onerror=null;this.src='{{ asset('img/travel_placeholder.png') }}'">
                                            <span class="spd-ev-pill">@if ($min > 0)<span class="badge badge-dark"><i class="fa fa-clock-o"></i> {{ intdiv($min, 60) }} h{{ $min % 60 ? ' ' . ($min % 60) . ' min' : '' }}</span>@endif
                                                <span class="badge badge-success">{{ $c['everyDay'] ? trans('lang.trw_every_day') : trans('lang.trw_some_days') }}</span></span>
                                        </a>
                                        <div class="spd-ev-body">
                                            <span class="spd-ev-cat">{{ $c['company']['name'] ?? '' }}</span>
                                            <h6 class="spd-ev-title"><a href="{{ $link }}">{{ $c['fromCity'] }}<span class="tr-arrow">→</span>{{ $c['toCity'] }}</a></h6>
                                            <div class="tr-stops">
                                                @if (!empty($c['from']['place']))<div><i class="fa fa-circle-o text-success"></i> {{ $c['from']['place'] }}</div>@endif
                                                @if (!empty($c['to']['place']))<div><i class="fa fa-map-marker text-danger"></i> {{ $c['to']['place'] }}</div>@endif
                                            </div>
                                            <div class="tr-times">@foreach (array_slice($c['times'], 0, 6) as $tm)<span>{{ $tm }}</span>@endforeach{{ count($c['times']) > 6 ? '…' : '' }}</div>
                                            <div class="spd-ev-foot">
                                                <span class="spd-ev-price">@if ($c['minPrice'] !== null)<small>{{ trans('lang.trw_price_from') }}</small><strong>{{ $money($c['minPrice'], $c['currency']) }}</strong>@endif</span>
                                                <a href="{{ $link }}" class="spd-ev-btn">{{ trans('lang.trw_view_departures') }}</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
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
    /* Leaving from / Going to: Select2 searching the served cities (and their stops) on the server, user 22 Dec */
    $(function () {
        if (!$.fn.select2) { return; }
        var URL = {!! json_encode(route('trw.places')) !!};
        var esc = function (t) { return $('<div>').text(t || '').html(); };
        $('.tr-select').each(function () {
            var $s = $(this), side = $s.data('side');
            $s.find('option').not(':selected').not('[value=""]').remove();
            $s.select2({
                width: '100%', placeholder: $s.data('placeholder'), allowClear: true, minimumInputLength: 0, dropdownParent: $s.parent(),
                ajax: {
                    url: URL, dataType: 'json', delay: 250, cache: true,
                    data: function (p) { return { side: side, q: p.term || '', from: side === 'to' ? ($('#trw_from').val() || '') : '' }; },
                    processResults: function (d) { return { results: (d && d.results) || [] }; }
                },
                templateResult: function (o) {
                    if (o.loading || !o.id) { return o.text; }
                    return $('<span>' + esc(o.text) + (o.places ? '<span class="tr-select-stops">' + esc(o.places) + '</span>' : '') + '</span>');
                },
                language: {
                    noResults: function () { return {!! json_encode(trans('lang.trw_no_city')) !!}; },
                    searching: function () { return {!! json_encode(trans('lang.trw_searching')) !!}; }
                }
            });
        });
        /* a new "from": the "to" is chosen again among the cities it serves */
        $('#trw_from').on('change', function () { $('#trw_to').val(null).trigger('change'); });
    });
</script>
</script>
