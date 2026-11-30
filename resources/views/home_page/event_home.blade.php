@include('layouts.app')
@include('layouts.header')
{{-- F5: the home of an Event section (the Event Service): its banners, the categories, featured and upcoming events.
     Rendered by the server (EventShopController::home); the region filter is applied in the browser, as for stores. --}}
<div class="siddhi-home-page event-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $b)
                        @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                        <div class="banner-item event-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $b['photo'] ?? '' }}" alt=""></a></div>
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

        <section class="top-categories">
            <div class="container">
                <form method="GET" action="{{ url('/') }}" class="input-group rounded shadow-sm overflow-hidden mb-4 mt-4" id="eventSearch">
                    @if ($category !== '')<input type="hidden" name="category" value="{{ $category }}">@endif
                    <input type="text" name="q" value="{{ $q }}" class="shadow-none border-0 form-control" placeholder="{{ trans('lang.event_search') }}">
                    <div class="input-group-append"><button class="btn btn-primary" type="submit"><i class="feather-search"></i></button></div>
                </form>
                @if ($categories)
                    <div class="title d-flex align-items-center"><h5>{{ trans('lang.event_categories') }}</h5></div>
                    <div class="row" id="append_categories">
                        <div class="col-md-2 top-cat-list"><a class="d-block text-center cat-link {{ $category === '' ? 'active' : '' }}" href="{{ url('/') }}"><span class="cat-img"><img alt="" src="{{ asset('img/event_placeholder.png') }}" class="img-fluid mb-2"></span><h4 class="m-0">{{ trans('lang.event_all') }}</h4></a></div>
                        @foreach ($categories as $c)
                            <div class="col-md-2 top-cat-list"><a class="d-block text-center cat-link {{ $category === $c['id'] ? 'active' : '' }}" href="{{ url('/') . '?category=' . urlencode($c['id']) }}"><span class="cat-img"><img alt="" src="{{ $c['photo'] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'" class="img-fluid mb-2"></span><h4 class="m-0">{{ $c['title'] ?? '' }}</h4></a></div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        @if ($featured && $category === '' && $q === '')
            <section class="popular-services">
                <div class="container">
                    <div class="title d-flex align-items-center"><h5>{{ trans('lang.event_featured') }}</h5></div>
                    <div class="row">@foreach ($featured as $e)@include('events._card', ['e' => $e])@endforeach</div>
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

        <section class="all-store-section">
            <div class="container">
                <div class="title d-flex align-items-center"><h5>{{ $q !== '' || $category !== '' ? trans('lang.event_results') : trans('lang.event_upcoming') }}</h5></div>
                <div class="row" id="all_events">
                    @foreach ($events as $e)@include('events._card', ['e' => $e])@endforeach
                </div>
                <p class="text-muted py-4 text-center" id="no_events" style="{{ $events ? 'display:none' : '' }}">{{ trans('lang.event_none') }}</p>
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
        if (!$('#all_events .event-card').length) { $('#no_events').show(); }
        if ($.fn.slick) {
            if ($('#top_banner .banner-item').length) { $('#top_banner').slick({ slidesToShow: 1, arrows: true }); }
            if ($('#middle_banner .banner-item').length) { $('#middle_banner').slick({ slidesToShow: 3, arrows: true }); }
        }
    });
</script>
