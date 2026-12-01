@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- F5: the home of an Event section, laid out like the Restaurant home (multivendor_home): the top banners, the
     categories, sections with "See All", the middle banners and every event. Rendered by the server
     (EventShopController::home); the region filter is applied in the browser, as for stores. --}}
@php
    $seeAll = function ($list) { return url('/') . '?list=' . $list . '#all_events_section'; };
    $filtered = $q !== '' || $category !== '' || $only !== '';
    $allTitle = $only === 'featured' ? trans('lang.event_featured') : ($only === 'week' ? trans('lang.event_this_week') : ($filtered ? trans('lang.event_results') : trans('lang.event_all_events')));
@endphp
<div class="siddhi-home-page event-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $b)
                        @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                        <div class="banner-item event-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $b['web_banner'] ?? ($b['photo'] ?? '') }}" onerror="this.onerror=null;this.src='{{ $b['photo'] ?? '' }}'" alt=""></a></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="ecommerce-content multi-vendore-content section-content">
        @if ($error)
            <div class="container mt-4"><div class="alert alert-danger">{{ $error }}</div></div>
        @endif

        @if ($categories)
            <section class="top-categories">
                <div class="container">
                    <div class="title d-flex align-items-center">
                        <h5>{{ trans('lang.event_categories') }}</h5>
                        @if ($category !== '')<span class="see-all ml-auto"><a href="{{ url('/') }}">{{ trans('lang.event_all') }}</a></span>@endif
                    </div>
                    <div class="append_categories" id="append_categories">
                        <div class="row">
                            @foreach ($categories as $c)
                                <div class="col-md-2 top-cat-list"><a class="d-block text-center cat-link {{ $category === $c['id'] ? 'active' : '' }}" href="{{ url('/') . '?category=' . urlencode($c['id']) . '#all_events_section' }}"><span class="cat-img"><img alt="" src="{{ $c['photo'] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'" class="img-fluid mb-2"></span><h4 class="m-0">{{ $c['title'] ?? '' }}</h4></a></div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>
        @endif

        @if (!$filtered && $featured)
            <section class="most-popular-store-section">
                <div class="container">
                    <div class="title d-flex align-items-center">
                        <h5>{{ trans('lang.event_featured') }}</h5>
                        <span class="see-all ml-auto"><a href="{{ $seeAll('featured') }}">{{ trans('lang.event_see_all') }}</a></span>
                    </div>
                    <div class="row spd-ev-grid" id="featured_events">@foreach (array_slice($featured, 0, 4, true) as $e)@include('events._card', ['e' => $e])@endforeach</div>
                </div>
            </section>
        @endif

        @if (!$filtered && $week)
            <section class="new-arrivals-section">
                <div class="container">
                    <div class="title d-flex align-items-center">
                        <h5>{{ trans('lang.event_this_week') }}</h5>
                        <span class="see-all ml-auto"><a href="{{ $seeAll('week') }}">{{ trans('lang.event_see_all') }}</a></span>
                    </div>
                    <div class="row spd-ev-grid" id="week_events">@foreach (array_slice($week, 0, 4, true) as $e)@include('events._card', ['e' => $e])@endforeach</div>
                </div>
            </section>
        @endif

        @if (!empty($banners['middle']))
            <section class="middle-banners">
                <div class="container">
                    <div id="middle_banner">
                        @foreach ($banners['middle'] as $b)
                            @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                            <div class="banner-item event-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                                <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}"><img src="{{ $b['photo'] ?? '' }}" alt=""></a></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section class="all-stores-section" id="all_events_section">
            <div class="container">
                <div class="title d-flex align-items-center flex-wrap">
                    <h5 class="mr-3">{{ $allTitle }}</h5>
                    <form method="GET" action="{{ url('/') }}" class="ml-auto d-flex" id="eventSearch" style="max-width:340px;width:100%">
                        @if ($category !== '')<input type="hidden" name="category" value="{{ $category }}">@endif
                        <div class="input-group input-group-sm">
                            <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="{{ trans('lang.event_search') }}">
                            <div class="input-group-append"><button class="btn btn-primary" type="submit"><i class="feather-search"></i></button></div>
                        </div>
                    </form>
                    @if ($filtered)<span class="see-all ml-3"><a href="{{ url('/') }}">{{ trans('lang.event_clear') }}</a></span>@endif
                </div>
                <div class="row spd-ev-grid" id="all_events">
                    @foreach ($events as $e)@include('events._card', ['e' => $e])@endforeach
                </div>
                <div class="text-center py-5" id="no_events" style="{{ $events ? 'display:none' : '' }}">
                    <img src="{{ asset('img/event_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                    <p class="text-muted mt-3 mb-0">{{ trans('lang.event_none') }}</p>
                </div>
            </div>
        </section>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(document).ready(async function () {
        /* the customer's region, as on the other home pages: an event of another region is not shown; no region = all */
        try {
            var region = typeof getActiveRegionId === 'function' ? await getActiveRegionId() : '';
            if (region) {
                $('.event-card').each(function () {
                    var r = $(this).data('region');
                    if (r && r !== region) { $(this).remove(); }
                });
                $('.event-banner').each(function () {
                    var rs = String($(this).data('regions') || '');
                    if (rs !== '' && rs.split(',').indexOf(region) < 0) { $(this).remove(); }
                });
            }
        } catch (e) {
            console.log('event region', e);
        }
        ['#featured_events', '#week_events'].forEach(function (id) {
            if (!$(id + ' .event-card').length) { $(id).closest('section').remove(); }
        });
        if (!$('#all_events .event-card').length) { $('#no_events').show(); }
        if ($.fn.slick) {
            if ($('#top_banner .banner-item').length) { $('#top_banner').slick({ slidesToShow: 1, arrows: true }); }
            if ($('#middle_banner .banner-item').length) { $('#middle_banner').slick({ slidesToShow: 3, arrows: true }); }
        }
    });
</script>
