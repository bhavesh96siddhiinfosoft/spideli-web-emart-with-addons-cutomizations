@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: a post's page, laid out like the Real Estate property page (user, 16 Dec): the photos (main + thumbnails) and
     the summary (section, kind, code, title, place, quantity, validity, interested, the price, the call to action), then the
     description and the details, and the "I'm interested" box. Anyone sees a published post (never who posted it: C7) and how
     many people are interested (C6); a signed-in customer whose documents are approved shows interest with a proposed price, a
     quantity and a message (C4, C5): only Spideli sees them. The poster sees their own post in any status, and edits it. --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $c = $item;
    $cur = strtoupper((string)($c['currency'] ?? ''));
    $cd = $currencies[$cur] ?? [];
    $side = in_array($c['section'] ?? '', Shop::SECTIONS, true) ? $c['section'] : 'available';
    $kind = in_array($c['kind'] ?? '', Shop::KINDS, true) ? $c['kind'] : 'product';
    $price = !empty($c['priceOnRequest']) ? trans('lang.cm_price_on_request') : (is_numeric($c['price'] ?? null) ? Shop::amount($c['price'], $cur, $cd) : '');
    $n = (int)($c['interestCount'] ?? 0);
    $photos = $c['photos'];
    $ph = asset('img/commodities_placeholder.png');
    $stCls = ['waiting' => 'warning', 'open' => 'success', 'in_progress' => 'info', 'settled' => 'primary', 'cancelled' => 'secondary', 'expired' => 'secondary', 'refused' => 'danger'];
@endphp
<style>
    .cm-gallery-main { background: #fbf6ec; border-radius: 16px; overflow: hidden; }
    .cm-gallery-main img { width: 100%; height: 420px; object-fit: cover; display: block; }
    .cm-gallery-main img.cm-ph { object-fit: contain; padding: 30px; }
    .cm-thumbs { display: flex; flex-wrap: wrap; margin-top: 10px; }
    .cm-thumbs img { width: 84px; height: 64px; object-fit: cover; border-radius: 8px; margin: 0 8px 8px 0; cursor: pointer; opacity: .8; }
    .cm-thumbs img.on { opacity: 1; outline: 2px solid var(--ev-accent); }
    .cm-features { display: flex; flex-wrap: wrap; }
    .cm-features div { width: 50%; padding: 8px 0; border-bottom: 1px dashed #eef0f3; }
    .cm-features small { display: block; color: #9ca3af; font-size: 12px; }
    .cm-features span { font-weight: 600; color: #14142b; white-space: pre-line; }
    @media (max-width: 575px) { .cm-features div { width: 100%; } .cm-gallery-main img { height: 260px; } }
</style>
<div class="product-detail-page pt-5 mb-5 commodities-detail-page" style="background:#f8f9fb">
    <div class="container position-relative pb-4">
        <a href="{{ url('/') }}?side={{ $side }}" class="small d-inline-block mb-3">&larr; {{ trans('lang.cm_centre_' . $side) }}</a>
        @if ($ok)<div class="alert alert-success" id="cm_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cm_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif

        <div class="row mb-4">
            <div class="col-lg-7 mb-4 mb-lg-0">
                <div class="cm-gallery-main"><img id="cm_main_photo" src="{{ $photos[0] ?? $ph }}" alt="" class="{{ $photos ? '' : 'cm-ph' }}" onerror="this.onerror=null;this.src='{{ $ph }}';this.className='cm-ph'"></div>
                @if (count($photos) > 1)
                    <div class="cm-thumbs" id="cm_thumbs">@foreach ($photos as $i => $p)<img src="{{ $p }}" alt="" class="{{ $i === 0 ? 'on' : '' }}" data-src="{{ $p }}" onerror="this.onerror=null;this.src='{{ $ph }}'">@endforeach</div>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="spd-ev-panel h-100 d-flex flex-column" id="cm_summary">
                    <div class="mb-2 d-flex flex-wrap align-items-center" style="gap:6px">
                        <span class="badge badge-{{ $side === 'available' ? 'success' : 'info' }}">{{ trans('lang.cm_side_' . $side) }}</span>
                        <span class="badge badge-light">{{ trans('lang.cm_kind_' . $kind) }}</span>
                        <span class="spd-ev-cat mb-0">{{ $c['code'] ?? '' }}</span>
                        @if ($mine)<span class="badge badge-{{ $stCls[$status] ?? 'secondary' }}" id="cm_status">{{ trans('lang.cm_status_' . $status) }}</span>@endif
                    </div>
                    <h2 class="font-weight-bold mb-3" id="cm_title" style="font-size:26px">{{ $c['title'] ?? '' }}</h2>
                    @if ($kind === 'product')
                        <div class="spd-ev-row"><span class="ic"><i class="fa fa-cubes"></i></span>
                            <span><span class="lb">{{ $c['productName'] ?? trans('lang.cm_product') }}</span><span class="vl">{{ Shop::qty($c['quantity'] ?? null) }} {{ $c['unit'] ?? '' }}</span></span></div>
                    @endif
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-map-marker"></i></span>
                        <span><span class="lb">{{ trans('lang.cm_place') }}</span><span class="vl">{{ $c['city'] ?? '' }}</span></span></div>
                    @if (($c['validUntil'] ?? null) instanceof DateTimeInterface)
                        <div class="spd-ev-row"><span class="ic"><i class="fa fa-calendar"></i></span>
                            <span><span class="lb">{{ trans('lang.cm_valid_until') }}</span><span class="vl">{{ Shop::display($c['validUntil']) }}</span></span></div>
                    @endif
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-users"></i></span>
                        <span><span class="lb">{{ trans('lang.cm_interested') }}</span><span class="vl" id="cm_count">{{ trans_choice('lang.cm_interested_count', $n, ['n' => $n]) }}</span></span></div>
                    <div class="mt-auto">
                        @if ($price !== '')
                            <div class="spd-ev-from" id="cm_price"><small>{{ $side === 'needs' ? trans('lang.cm_target_price') : trans('lang.cm_price') }}</small><strong>{{ $price }}</strong>@if (empty($c['priceOnRequest']) && !empty($c['unit'])) <small class="d-inline">/ {{ $c['unit'] }}</small>@endif</div>
                        @endif
                        @if ($mine)
                            @if (in_array($status, Shop::EDITABLE, true))<a href="{{ route('com.edit', $c['id']) }}" class="spd-ev-buy" id="cm_edit_btn"><i class="fa fa-pencil mr-1"></i> {{ trans('lang.cm_edit_post') }}</a>@endif
                        @else
                            <a href="#cm_interest" class="spd-ev-buy" id="cm_cta">{{ $myInterest ? trans('lang.cm_you_are_interested') : trans('lang.cm_interest_button') }}</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                @if (!empty($c['description']) || $kind === 'service')
                <div class="spd-ev-panel mb-4">
                    <h4 class="spd-ev-h"><i class="fa fa-align-left mr-2"></i>{{ trans('lang.cm_description') }}</h4>
                    @if ($kind === 'service')<p class="font-weight-bold mb-2">{{ $side === 'needs' ? trans('lang.cm_looking_for') : trans('lang.cm_offered') }}</p><div class="spd-ev-text mb-3" id="cm_looking">{{ $c['lookingFor'] ?? '' }}</div>@endif
                    <div class="spd-ev-text" id="cm_desc">{{ $c['description'] ?? '' }}</div>
                </div>
                @endif
                <div class="spd-ev-panel mb-4" id="cm_details">
                    <h4 class="spd-ev-h"><i class="fa fa-list mr-2"></i>{{ trans('lang.cm_details') }}</h4>
                    <div class="cm-features">
                        <div><small>{{ trans('lang.cm_code') }}</small><span>{{ $c['code'] ?? '' }}</span></div>
                        <div><small>{{ trans('lang.cm_post_where') }}</small><span>{{ trans('lang.cm_centre_' . $side) }} · {{ trans('lang.cm_kind_' . $kind) }}</span></div>
                        @if ($kind === 'product')
                            <div><small>{{ trans('lang.cm_product') }}</small><span>{{ $c['productName'] ?? '' }}</span></div>
                            <div><small>{{ trans('lang.cm_quantity') }}</small><span>{{ Shop::qty($c['quantity'] ?? null) }} {{ $c['unit'] ?? '' }}</span></div>
                            @if (!empty($c['quality']))<div><small>{{ trans('lang.cm_quality') }}</small><span>{{ $c['quality'] }}</span></div>@endif
                            @if ($price !== '')<div><small>{{ $side === 'needs' ? trans('lang.cm_target_price') : trans('lang.cm_price') }}</small><span>{{ $price }}@if (empty($c['priceOnRequest']) && !empty($c['unit'])) / {{ $c['unit'] }}@endif</span></div>@endif
                        @endif
                        <div><small>{{ trans('lang.cm_place') }}</small><span>{{ $c['city'] ?? '' }}</span></div>
                        @if (($c['validUntil'] ?? null) instanceof DateTimeInterface)<div><small>{{ trans('lang.cm_valid_until') }}</small><span>{{ Shop::display($c['validUntil']) }}</span></div>@endif
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="spd-ev-panel mb-4" id="cm_interest">
                    @if ($mine)
                        <h4 class="spd-ev-h">{{ trans('lang.cm_your_post') }}</h4>
                        <p class="text-muted" id="cm_mine_help">{{ trans('lang.cm_your_post_help_' . (in_array($status, ['waiting', 'refused', 'open'], true) ? $status : 'other')) }}</p>
                        @if ($status === 'refused' && $refusedReason !== '')<div class="alert alert-danger small">{{ trans('lang.cm_refused_because', ['reason' => $refusedReason]) }}</div>@endif
                        <a href="{{ route('com.mine') }}" class="btn btn-outline-primary btn-block">{{ trans('lang.cm_my') }}</a>
                    @elseif ($myInterest)
                        <h4 class="spd-ev-h">{{ trans('lang.cm_you_are_interested') }}</h4>
                        <ul class="list-unstyled mb-2" id="cm_my_interest">
                            @if (is_numeric($myInterest['price'] ?? null))<li class="d-flex justify-content-between py-1"><span class="text-muted">{{ trans('lang.cm_your_price') }}</span><strong>{{ Shop::amount($myInterest['price'], $cur, $cd) }}</strong></li>@endif
                            @if (is_numeric($myInterest['quantity'] ?? null))<li class="d-flex justify-content-between py-1"><span class="text-muted">{{ trans('lang.cm_quantity') }}</span><strong>{{ Shop::qty($myInterest['quantity']) }} {{ $c['unit'] ?? '' }}</strong></li>@endif
                            @if (!empty($myInterest['message']))<li class="py-1"><span class="text-muted d-block">{{ trans('lang.cm_message') }}</span>{{ $myInterest['message'] }}</li>@endif
                        </ul>
                        <p class="small text-muted mb-0">{{ trans('lang.cm_interest_after') }}</p>
                    @elseif ($docState === null)
                        <h4 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h4>
                        <p class="text-muted">{{ trans('lang.cm_sign_in_help') }}</p>
                        <a href="{{ route('login') }}" class="spd-ev-buy" id="cm_sign_in">{{ trans('lang.cm_sign_in') }}</a>
                    @elseif ($docState !== 'approved')
                        <h4 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h4>
                        <p class="text-muted" id="cm_docs_needed">{{ $docState === 'pending' ? trans('lang.cm_docs_waiting') : trans('lang.cm_docs_needed') }}</p>
                        <a href="{{ route('com.documents') }}" class="btn btn-outline-primary btn-block">{{ trans('lang.cm_docs_send') }}</a>
                    @else
                        <form method="POST" action="{{ route('com.interest', $c['id']) }}" id="cm_interest_form">@csrf
                            <h4 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h4>
                            @if ($kind === 'product')
                                <div class="form-group"><label for="ci_price">{{ $side === 'available' ? trans('lang.cm_proposed_price') : trans('lang.cm_your_price') }} ({{ $cur }}{{ !empty($c['unit']) ? ' / ' . $c['unit'] : '' }}) @if ($side === 'available')<span class="text-danger">*</span>@endif</label>
                                    <input type="number" class="form-control" id="ci_price" name="price" min="0" step="any" value="{{ old('price') }}" @if ($side === 'available') required @endif></div>
                                <div class="form-group"><label for="ci_qty">{{ $side === 'available' ? trans('lang.cm_qty_wanted') : trans('lang.cm_qty_have') }} ({{ $c['unit'] ?? '' }}) @if ($side === 'needs')<span class="text-danger">*</span>@endif</label>
                                    <input type="number" class="form-control" id="ci_qty" name="quantity" min="0" step="any" value="{{ old('quantity') }}" @if ($side === 'needs') required @endif></div>
                            @else
                                <div class="form-group"><label for="ci_price">{{ trans('lang.cm_your_price') }} ({{ $cur }})</label>
                                    <input type="number" class="form-control" id="ci_price" name="price" min="0" step="any" value="{{ old('price') }}"></div>
                            @endif
                            <div class="form-group"><label for="ci_msg">{{ trans('lang.cm_message') }} @if ($kind === 'service')<span class="text-danger">*</span>@endif</label>
                                <textarea class="form-control" id="ci_msg" name="message" rows="3" maxlength="500" @if ($kind === 'service') required @endif>{{ old('message') }}</textarea></div>
                            <button type="submit" class="spd-ev-buy" id="cm_interest_send">{{ trans('lang.cm_interest_button') }}</button>
                            <p class="small text-muted mt-2 mb-0">{{ trans('lang.cm_interest_help') }}</p>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
<script>
    document.querySelectorAll('#cm_thumbs img').forEach(function (t) {
        t.addEventListener('click', function () {
            var main = document.getElementById('cm_main_photo'); main.src = t.getAttribute('data-src'); main.className = '';
            document.querySelectorAll('#cm_thumbs img').forEach(function (x) { x.classList.remove('on'); }); t.classList.add('on');
        });
    });
</script>
@include('layouts.nav')
