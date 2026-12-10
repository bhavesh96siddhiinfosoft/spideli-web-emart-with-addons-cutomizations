@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate: the home of a Real Estate section, laid out like the Event home (event_home): the top banners, the
     property types, the search, the featured properties, the middle banners and every published property. Rendered by
     the server (RealEstateShopController::home); the region filter is applied in the browser, as for events. --}}
@php
    use App\Services\RealEstateShop;
    $q = function (array $set) use ($f) {
        $params = array_filter(array_merge(['purpose' => $f['purpose'], 'type' => $f['type'], 'city' => $f['city'], 'min' => $f['min'], 'max' => $f['max'], 'rooms' => $f['rooms'] ?: null], $set),
            function ($v) { return $v !== null && $v !== ''; });
        return url('/') . ($params ? '?' . http_build_query($params) : '') . '#all_properties_section';
    };
@endphp
<style>
    .re-search { background: #fff; border: 1px solid #eef0f3; border-radius: 16px; padding: 16px; margin-top: 24px; }
    .re-search .form-control, .re-search .btn { height: 42px; }
    .re-tabs a { display: inline-block; padding: 6px 16px; border-radius: 20px; margin: 0 6px 8px 0; background: #f3f4f6; color: #14142b; font-weight: 600; font-size: 14px; }
    .re-tabs a.active { background: var(--ev-accent); color: #fff; }
</style>
<div class="siddhi-home-page realestate-home">
    @if (!empty($banners['top']))
        <div class="ecommerce-banner multivendor-banner section-content">
            <div class="ecommerce-inner">
                <div id="top_banner">
                    @foreach ($banners['top'] as $b)
                        @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                        <div class="banner-item re-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                            <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}" @if ($link && strpos($link, url('/')) !== 0) target="_blank" rel="noopener noreferrer" @endif><img src="{{ $b['web_banner'] ?? ($b['photo'] ?? '') }}" onerror="this.onerror=null;this.src='{{ $b['photo'] ?? '' }}'" alt=""></a></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="ecommerce-content multi-vendore-content section-content">
        <div class="container">
            @if ($error)
                <div class="alert alert-danger mt-4">{{ $error }}</div>
            @endif
            {{-- the paid estimate (user, 9 Dec): a client asks an agency to estimate their property --}}
            <div class="d-flex flex-wrap align-items-center justify-content-between mt-4 p-3" style="background:#fff;border:1px solid #eef0f3;border-radius:16px;gap:10px" id="re_estimate_box">
                <div><strong>{{ trans('lang.re_est_title') }}</strong><div class="small text-muted">{{ trans('lang.re_est_teaser') }}</div></div>
                <a href="{{ route('re.estimate') }}" class="btn btn-outline-primary" id="re_estimate_btn"><i class="fa fa-calculator mr-1"></i> {{ trans('lang.re_est_button') }}</a>
            </div>
            {{-- the search (RE3: rent or buy, type, city, price, bedrooms) --}}
            <form method="GET" action="{{ url('/') }}" class="re-search" id="reSearch">
                <div class="re-tabs mb-2">
                    <a href="{{ $q(['purpose' => null]) }}" class="{{ $f['purpose'] === '' ? 'active' : '' }}">{{ trans('lang.re_all') }}</a>
                    <a href="{{ $q(['purpose' => 'rent']) }}" class="{{ $f['purpose'] === 'rent' ? 'active' : '' }}">{{ trans('lang.re_to_rent') }}</a>
                    <a href="{{ $q(['purpose' => 'sale']) }}" class="{{ $f['purpose'] === 'sale' ? 'active' : '' }}">{{ trans('lang.re_to_buy') }}</a>
                </div>
                @if ($f['purpose'] !== '')<input type="hidden" name="purpose" value="{{ $f['purpose'] }}">@endif
                <div class="form-row">
                    <div class="col-md-3 mb-2">
                        <select name="type" class="form-control" aria-label="{{ trans('lang.re_type') }}">
                            <option value="">{{ trans('lang.re_any_type') }}</option>
                            @foreach ($types as $t)
                                <option value="{{ $t['id'] }}" {{ $f['type'] === $t['id'] ? 'selected' : '' }}>{{ RealEstateShop::typeName($t) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2"><input type="text" name="city" value="{{ $f['city'] }}" maxlength="60" class="form-control" placeholder="{{ trans('lang.re_city_or_district') }}"></div>
                    <div class="col-md-2 col-6 mb-2"><input type="number" name="min" value="{{ $f['min'] }}" min="0" step="any" class="form-control" placeholder="{{ trans('lang.re_price_min') }}"></div>
                    <div class="col-md-2 col-6 mb-2"><input type="number" name="max" value="{{ $f['max'] }}" min="0" step="any" class="form-control" placeholder="{{ trans('lang.re_price_max') }}"></div>
                    <div class="col-md-1 col-6 mb-2">
                        <select name="rooms" class="form-control" aria-label="{{ trans('lang.re_bedrooms') }}">
                            <option value="">{{ trans('lang.re_bedrooms_short') }}</option>
                            @foreach ([1, 2, 3, 4, 5] as $r)<option value="{{ $r }}" {{ $f['rooms'] === $r ? 'selected' : '' }}>{{ $r }}+</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-1 col-6 mb-2"><button type="submit" class="btn btn-primary btn-block" aria-label="{{ trans('lang.re_search') }}"><i class="feather-search"></i></button></div>
                </div>
            </form>
        </div>

        @if ($types)
            <section class="top-categories">
                <div class="container">
                    <div class="title d-flex align-items-center"><h5>{{ trans('lang.re_property_types') }}</h5></div>
                    <div class="row">
                        @foreach ($types as $t)
                            <div class="col-md-2 col-4 top-cat-list"><a class="d-block text-center cat-link {{ $f['type'] === $t['id'] ? 'active' : '' }}" href="{{ $q(['type' => $t['id']]) }}"><span class="cat-img"><img alt="" src="{{ $t['photo'] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'" class="img-fluid mb-2"></span><h4 class="m-0">{{ RealEstateShop::typeName($t) }}</h4></a></div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($featured)
            <section class="most-popular-store-section">
                <div class="container">
                    <div class="title d-flex align-items-center"><h5>{{ trans('lang.re_featured_properties') }}</h5></div>
                    <div class="row spd-ev-grid" id="featured_properties">@foreach (array_slice($featured, 0, 4, true) as $p)@include('realestate._card', ['p' => $p])@endforeach</div>
                </div>
            </section>
        @endif

        {{-- RE6 (client, 10 Dec): construction projects and pre-sales (the basics only, D35) --}}
        @if (!empty($projects))
            <section class="most-popular-store-section" id="re_projects_section">
                <div class="container">
                    <div class="title d-flex align-items-center"><h5>{{ trans('lang.rps_title') }}</h5>
                        <span class="see-all ml-auto"><a href="{{ route('re.projects') }}" id="re_projects_all">{{ trans('lang.rps_see_all') }}</a></span></div>
                    <div class="row spd-ev-grid" id="re_projects">@foreach (array_slice($projects, 0, 4, true) as $p)@include('realestate._project_card', ['p' => $p])@endforeach</div>
                </div>
            </section>
        @endif

        @if (!empty($banners['middle']))
            <section class="middle-banners">
                <div class="container">
                    <div id="middle_banner">
                        @foreach ($banners['middle'] as $b)
                            @php $link = \App\Services\EventShop::bannerLink($b); @endphp
                            <div class="banner-item re-banner" data-regions="{{ implode(',', (array)($b['regionIds'] ?? [])) }}">
                                <div class="banner-img"><a href="{{ $link ?? 'javascript:void(0)' }}"><img src="{{ $b['photo'] ?? '' }}" alt=""></a></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section class="all-stores-section" id="all_properties_section">
            <div class="container">
                <div class="title d-flex align-items-center flex-wrap">
                    <h5 class="mr-3">{{ $filtered ? trans('lang.re_results') : trans('lang.re_all_properties') }}</h5>
                    @if ($filtered)<span class="see-all ml-auto"><a href="{{ url('/') }}">{{ trans('lang.re_clear') }}</a></span>@endif
                </div>
                <div class="row spd-ev-grid" id="all_properties">
                    @foreach ($properties as $p)@include('realestate._card', ['p' => $p])@endforeach
                </div>
                <div class="text-center py-5" id="no_properties" style="{{ $properties ? 'display:none' : '' }}">
                    <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                    <p class="text-muted mt-3 mb-0">{{ trans('lang.re_none') }}</p>
                </div>
            </div>
        </section>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(document).ready(async function () {
        /* the customer's region, as on the other home pages: a property of another region is not shown; no region = all */
        try {
            var region = typeof getActiveRegionId === 'function' ? await getActiveRegionId() : '';
            if (region) {
                $('.re-card').each(function () {
                    var r = $(this).data('region');
                    if (r && r !== region) { $(this).remove(); }
                });
                $('.re-banner').each(function () {
                    var rs = String($(this).data('regions') || '');
                    if (rs !== '' && rs.split(',').indexOf(region) < 0) { $(this).remove(); }
                });
            }
        } catch (e) {
            console.log('real estate region', e);
        }
        if (!$('#re_projects .re-card').length) { $('#re_projects_section').remove(); }
        if (!$('#featured_properties .re-card').length) { $('#featured_properties').closest('section').remove(); }
        if (!$('#all_properties .re-card').length) { $('#no_properties').show(); }
        if ($.fn.slick) {
            if ($('#top_banner .banner-item').length) { $('#top_banner').slick({ slidesToShow: 1, arrows: true }); }
            if ($('#middle_banner .banner-item').length) { $('#middle_banner').slick({ slidesToShow: 3, arrows: true }); }
        }
    });
</script>
