@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate: a property page (RE3, RE7), laid out like the event page: photos, price(s), the essentials, who lists
     it, the description and features, the address and map, and the client's request (visit, rent, buy). --}}
@php
    use App\Services\RealEstateShop;
    $p = $property;
    $cur = $currency;
    $money = function ($v) use ($currencyData, $cur) { return RealEstateShop::price($v, $currencyData, $cur); };
    $purpose = (string)($p['purpose'] ?? '');
    $photos = array_values(array_filter(is_array($p['photos'] ?? null) ? $p['photos'] : [], function ($u) { return is_string($u) && preg_match('#^https?://#i', $u); }));
    $ft = is_array($p['features'] ?? null) ? $p['features'] : [];
    $labels = ['area' => 're_area', 'landArea' => 're_land_area', 'bedrooms' => 're_bedrooms', 'bathrooms' => 're_bathrooms', 'floors' => 're_floors',
        'furnished' => 're_furnished', 'parking' => 're_parking', 'water' => 're_water', 'electricity' => 're_electricity'];
    $lat = is_numeric($p['location']['latitude'] ?? null) ? (float)$p['location']['latitude'] : null;
    $lng = is_numeric($p['location']['longitude'] ?? null) ? (float)$p['location']['longitude'] : null;
    $hasMap = $lat !== null && $lng !== null && !($lat == 0 && $lng == 0);
    $oldKind = old('kind', $kinds[0] ?? 'visit');
    $oldSlots = (array)old('slots', []);
    $today = (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone'))))->format('Y-m-d');
@endphp
<style>
    .re-gallery-main img { width: 100%; height: 420px; object-fit: cover; border-radius: 16px; }
    .re-thumbs { display: flex; flex-wrap: wrap; margin-top: 10px; }
    .re-thumbs img { width: 84px; height: 64px; object-fit: cover; border-radius: 8px; margin: 0 8px 8px 0; cursor: pointer; opacity: .8; }
    .re-thumbs img.on { opacity: 1; outline: 2px solid var(--ev-accent); }
    .re-features { display: flex; flex-wrap: wrap; }
    .re-features div { width: 50%; padding: 8px 0; border-bottom: 1px dashed #eef0f3; }
    .re-features small { display: block; color: #9ca3af; font-size: 12px; }
    .re-features span { font-weight: 600; color: #14142b; }
    .re-kinds label { display: inline-block; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 14px; margin: 0 8px 8px 0; cursor: pointer; font-weight: 600; }
    .re-kinds input { margin-right: 6px; }
    @media (max-width: 575px) { .re-features div { width: 100%; } .re-gallery-main img { height: 260px; } }
</style>
<div class="product-detail-page pt-5 mb-5 realestate-detail-page" style="background:#f8f9fb">
    <div class="container position-relative pb-4">
        @if ($error)
            <div class="alert alert-danger" id="re_error">{{ $error }}</div>
        @endif

        <div class="row mb-4">
            <div class="col-lg-7 mb-4 mb-lg-0">
                <div class="re-gallery-main"><img id="re_main_photo" src="{{ $photos[0] ?? '' }}" alt="" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'"></div>
                @if (count($photos) > 1)
                    <div class="re-thumbs">@foreach ($photos as $i => $ph)<img src="{{ $ph }}" alt="" class="{{ $i === 0 ? 'on' : '' }}" data-src="{{ $ph }}" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'">@endforeach</div>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="spd-ev-panel h-100 d-flex flex-column">
                    <div class="mb-2">
                        <span class="badge badge-{{ $purpose === 'sale' ? 'dark' : ($purpose === 'rent' ? 'success' : 'info') }}">{{ in_array($purpose, RealEstateShop::PURPOSES, true) ? trans('lang.re_purpose_' . $purpose) : '' }}</span>
                        @if ($type)<span class="spd-ev-cat ml-1 mb-0">{{ RealEstateShop::typeName($type) }}</span>@endif
                    </div>
                    <h2 class="font-weight-bold mb-3" id="re_title" style="font-size:26px">{{ $p['title'] ?? '' }}</h2>
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-map-marker"></i></span>
                        <span><span class="lb">{{ trans('lang.re_where') }}</span><span class="vl"><span class="re-address" data-address="{{ json_encode(is_array($p['address'] ?? null) ? $p['address'] : ['address' => (string)($p['address'] ?? '')]) }}"></span></span>
                            <span class="small text-muted d-block">{{ trim(($p['district'] ?? '') . (!empty($p['district']) && !empty($p['city']) ? ', ' : '') . ($p['city'] ?? '')) }}</span></span></div>
                    <div class="spd-ev-row"><span class="ic"><i class="fa {{ $lister['kind'] === 'agency' ? 'fa-building' : 'fa-user' }}"></i></span>
                        <span><span class="lb">{{ $lister['kind'] === 'agency' ? trans('lang.re_listed_by_agency') : trans('lang.re_listed_by_owner') }}</span>
                            <span class="vl" id="re_lister">{{ $lister['name'] !== '' ? $lister['name'] : trans('lang.re_owner') }}
                                @if ($lister['verified'])<i class="fa fa-check-circle" style="color:#0FBF00" title="{{ trans('lang.re_verified') }}"></i>@endif</span></span></div>
                    @if (($p['availableFrom'] ?? null) instanceof DateTimeInterface)
                        <div class="spd-ev-row"><span class="ic"><i class="fa fa-calendar"></i></span>
                            <span><span class="lb">{{ trans('lang.re_available_from') }}</span><span class="vl">{{ $p['availableFrom']->format('d M Y') }}</span></span></div>
                    @endif
                    <div class="mt-auto" id="re_prices">
                        @if (in_array($purpose, ['rent', 'both'], true) && is_numeric($p['rent']['amount'] ?? null))
                            <div class="spd-ev-from"><small>{{ trans('lang.re_rent') }}</small><strong>{{ $money($p['rent']['amount']) }}</strong> <small class="d-inline">{{ trans('lang.re_per_month') }}</small>
                                @if (!empty($p['rent']['charges']) && is_numeric($p['rent']['charges']))<small>{{ trans('lang.re_charges') }}: {{ $money($p['rent']['charges']) }}</small>@endif
                                @if (!empty($p['rent']['depositMonths']))<small>{{ trans('lang.re_deposit_months', ['n' => (int)$p['rent']['depositMonths']]) }}</small>@endif</div>
                        @endif
                        @if (in_array($purpose, ['sale', 'both'], true))
                            <div class="spd-ev-from"><small>{{ trans('lang.re_sale_price') }}</small><strong>{{ !empty($p['sale']['onRequest']) ? trans('lang.re_price_on_request') : $money($p['sale']['price'] ?? null) }}</strong></div>
                        @endif
                        <a href="#request" class="spd-ev-buy">{{ trans('lang.re_contact_cta') }}</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <div class="spd-ev-panel mb-4">
                    <h4 class="spd-ev-h"><i class="fa fa-align-left"></i>{{ trans('lang.re_description') }}</h4>
                    <div class="spd-ev-text">{{ $p['description'] ?? '' }}</div>
                </div>
                <div class="spd-ev-panel mb-4">
                    <h4 class="spd-ev-h"><i class="fa fa-list"></i>{{ trans('lang.re_features') }}</h4>
                    <div class="re-features">
                        @foreach ($labels as $k => $label)
                            @if (array_key_exists($k, $ft) && is_scalar($ft[$k]) && $ft[$k] !== '' && $ft[$k] !== false)
                                <div><small>{{ trans('lang.' . $label) }}</small><span>{{ is_bool($ft[$k]) ? trans('lang.re_yes') : $ft[$k] . (in_array($k, ['area', 'landArea'], true) ? ' m²' : '') }}</span></div>
                            @endif
                        @endforeach
                        @if (!empty($ft['other']) && is_array($ft['other']))<div style="width:100%"><small>{{ trans('lang.re_other_features') }}</small><span>{{ implode(', ', array_filter($ft['other'], 'is_string')) }}</span></div>@endif
                    </div>
                </div>
                @if ($hasMap)
                    <div class="spd-ev-panel mb-4">
                        <h4 class="spd-ev-h"><i class="fa fa-map"></i>{{ trans('lang.re_location') }}</h4>
                        <a href="{{ 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="fa fa-map-marker mr-1"></i> {{ trans('lang.re_on_map') }}</a>
                    </div>
                @endif
                @if (!empty($p['videoUrl']) && preg_match('#^https://#i', $p['videoUrl']))
                    <div class="spd-ev-panel mb-4">
                        <h4 class="spd-ev-h"><i class="fa fa-play-circle"></i>{{ trans('lang.re_video') }}</h4>
                        <a href="{{ $p['videoUrl'] }}" target="_blank" rel="noopener">{{ $p['videoUrl'] }}</a>
                    </div>
                @endif
            </div>
            <div class="col-lg-4">
                {{-- the request: visit, rent, buy (nothing is paid here) --}}
                <div class="spd-ev-panel mb-4" id="request">
                    <h4 class="spd-ev-h"><i class="fa fa-envelope"></i>{{ trans('lang.re_your_request') }}</h4>
                    @guest
                        <p class="text-muted">{{ trans('lang.re_sign_in_to_ask') }}</p>
                        <a href="{{ route('login') }}" class="spd-ev-buy">{{ trans('lang.re_sign_in') }}</a>
                    @else
                        <form method="POST" action="{{ route('re.request', $p['id']) }}" id="reRequestForm" novalidate>
                            @csrf
                            <div class="re-kinds">
                                @foreach ($kinds as $k)
                                    <label for="kind_{{ $k }}"><input type="radio" id="kind_{{ $k }}" name="kind" value="{{ $k }}" {{ $oldKind === $k ? 'checked' : '' }}>{{ trans('lang.re_kind_' . $k) }}</label>
                                @endforeach
                            </div>
                            <div class="re-slots mt-2">
                                <label class="small text-muted mb-1">{{ trans('lang.re_preferred_slots') }}</label>
                                @foreach ([0, 1] as $i)
                                    <div class="form-row mb-2">
                                        <div class="col-7"><input type="date" name="slots[{{ $i }}][date]" min="{{ $today }}" class="form-control" value="{{ $oldSlots[$i]['date'] ?? '' }}" aria-label="{{ trans('lang.re_date') }}"></div>
                                        <div class="col-5"><input type="time" name="slots[{{ $i }}][time]" class="form-control" value="{{ $oldSlots[$i]['time'] ?? '' }}" aria-label="{{ trans('lang.re_time') }}"></div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="re-offer mt-2" style="display:none">
                                <label class="small text-muted mb-1" for="re_offer">{{ trans('lang.re_offered_price') }} ({{ $cur }})</label>
                                <input type="number" id="re_offer" name="offeredPrice" min="0" step="any" class="form-control" value="{{ old('offeredPrice') }}">
                            </div>
                            <label class="small text-muted mb-1 mt-2" for="re_message">{{ trans('lang.re_message') }}</label>
                            <textarea id="re_message" name="message" rows="4" maxlength="1000" class="form-control">{{ old('message') }}</textarea>
                            <button type="submit" class="spd-ev-buy mt-3" id="reSendBtn">{{ trans('lang.re_send_request') }}</button>
                            <p class="text-muted small mt-2 mb-0">{{ trans('lang.re_request_note') }}</p>
                        </form>
                    @endguest
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(function () {
        $('.re-address').each(function () {
            var a = {};
            try { a = JSON.parse($(this).attr('data-address') || '{}'); } catch (e) {}
            $(this).text(typeof spideliFormatAddress === 'function' ? spideliFormatAddress(a) : '');
        });
        $(document).on('click', '.re-thumbs img', function () {
            $('#re_main_photo').attr('src', $(this).data('src'));
            $('.re-thumbs img').removeClass('on');
            $(this).addClass('on');
        });
        function kindChanged() {
            var k = $('input[name=kind]:checked').val();
            $('.re-offer').toggle(k === 'buy');
        }
        $(document).on('change', 'input[name=kind]', kindChanged);
        kindChanged();
        $('#reRequestForm').on('submit', function () {
            $('#reSendBtn').prop('disabled', true);
        });
    });
</script>
