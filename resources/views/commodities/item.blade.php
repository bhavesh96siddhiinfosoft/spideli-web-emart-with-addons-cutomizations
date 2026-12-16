@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities: a post's page. Anyone sees a published post (never who posted it: C7) and how many people are interested
     (C6); a signed-in customer whose documents are approved shows interest with a proposed price, a quantity and a message
     (C4, C5): only Spideli sees them. The poster sees their own post in any status. --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $c = $item;
    $cur = strtoupper((string)($c['currency'] ?? ''));
    $cd = $currencies[$cur] ?? [];
    $side = in_array($c['section'] ?? '', Shop::SECTIONS, true) ? $c['section'] : 'available';
    $kind = in_array($c['kind'] ?? '', Shop::KINDS, true) ? $c['kind'] : 'product';
    $price = !empty($c['priceOnRequest']) ? trans('lang.cm_price_on_request') : (is_numeric($c['price'] ?? null) ? Shop::amount($c['price'], $cur, $cd) : '');
    $n = (int)($c['interestCount'] ?? 0);
    $stCls = ['waiting' => 'warning', 'open' => 'success', 'in_progress' => 'info', 'settled' => 'primary', 'cancelled' => 'secondary', 'expired' => 'secondary', 'refused' => 'danger'];
@endphp
<style>
    .cm-photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; }
    .cm-photos img { width: 100%; height: 120px; object-fit: cover; border-radius: 10px; }
    .cm-main-photo { width: 100%; max-height: 380px; object-fit: cover; border-radius: 16px; background: #fbf6ec; }
    .cm-facts li { display: flex; padding: 8px 0; border-bottom: 1px solid #f1f2f5; }
    .cm-facts li span:first-child { width: 170px; flex-shrink: 0; color: #6b7280; }
</style>
<div class="siddhi-popular">
    <div class="container py-5">
        <a href="{{ url('/') }}?side={{ $side }}" class="small">&larr; {{ trans('lang.cm_centre_' . $side) }}</a>
        <div class="d-flex flex-wrap align-items-center mt-2 mb-1" style="gap:8px">
            <span class="badge badge-{{ $side === 'available' ? 'success' : 'info' }} px-3 py-2">{{ trans('lang.cm_side_' . $side) }}</span>
            <span class="badge badge-light px-3 py-2">{{ trans('lang.cm_kind_' . $kind) }}</span>
            <span class="text-muted small">{{ $c['code'] ?? '' }}</span>
            @if ($mine)<span class="badge badge-{{ $stCls[$status] ?? 'secondary' }} px-3 py-2" id="cm_status">{{ trans('lang.cm_status_' . $status) }}</span>@endif
        </div>
        <h3 class="font-weight-bold mb-3" id="cm_title">{{ $c['title'] ?? '' }}</h3>
        @if ($ok)<div class="alert alert-success" id="cm_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cm_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        <div class="row">
            <div class="col-lg-7 mb-4">
                <img class="cm-main-photo mb-3" alt="" src="{{ $c['photos'][0] ?? asset('img/commodities_placeholder.png') }}" onerror="this.onerror=null;this.src='{{ asset('img/commodities_placeholder.png') }}';this.style.objectFit='contain';this.style.height='260px'" @if (empty($c['photos'])) style="object-fit:contain;height:260px" @endif>
                @if (count($c['photos']) > 1)<div class="cm-photos mb-3">@foreach (array_slice($c['photos'], 1) as $ph)<a href="{{ $ph }}" target="_blank" rel="noopener"><img src="{{ $ph }}" alt=""></a>@endforeach</div>@endif
                <div class="spd-ev-panel">
                    <h5 class="spd-ev-h">{{ trans('lang.cm_details') }}</h5>
                    <ul class="list-unstyled cm-facts mb-3">
                        @if ($kind === 'product')
                            <li><span>{{ trans('lang.cm_product') }}</span><span>{{ $c['productName'] ?? '' }}</span></li>
                            <li><span>{{ trans('lang.cm_quantity') }}</span><span>{{ Shop::qty($c['quantity'] ?? null) }} {{ $c['unit'] ?? '' }}</span></li>
                            @if (!empty($c['quality']))<li><span>{{ trans('lang.cm_quality') }}</span><span>{{ $c['quality'] }}</span></li>@endif
                            @if ($price !== '')<li><span>{{ $side === 'needs' ? trans('lang.cm_target_price') : trans('lang.cm_price') }}</span><span id="cm_price">{{ $price }}@if (empty($c['priceOnRequest']) && !empty($c['unit'])) / {{ $c['unit'] }}@endif</span></li>@endif
                        @else
                            <li><span>{{ $side === 'needs' ? trans('lang.cm_looking_for') : trans('lang.cm_offered') }}</span><span style="white-space:pre-line">{{ $c['lookingFor'] ?? '' }}</span></li>
                        @endif
                        <li><span>{{ trans('lang.cm_place') }}</span><span>{{ $c['city'] ?? '' }}</span></li>
                        @if (($c['validUntil'] ?? null) instanceof DateTimeInterface)<li><span>{{ trans('lang.cm_valid_until') }}</span><span>{{ Shop::display($c['validUntil']) }}</span></li>@endif
                        <li><span>{{ trans('lang.cm_interested') }}</span><span id="cm_count">{{ trans_choice('lang.cm_interested_count', $n, ['n' => $n]) }}</span></li>
                    </ul>
                    @if (!empty($c['description']))<p class="mb-0" style="white-space:pre-line">{{ $c['description'] }}</p>@endif
                </div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="spd-ev-panel" id="cm_side_panel">
                    @if ($mine)
                        <h5 class="spd-ev-h">{{ trans('lang.cm_your_post') }}</h5>
                        <p class="text-muted" id="cm_mine_help">{{ trans('lang.cm_your_post_help_' . (in_array($status, ['waiting', 'refused', 'open'], true) ? $status : 'other')) }}</p>
                        @if ($status === 'refused' && $refusedReason !== '')<div class="alert alert-danger small">{{ trans('lang.cm_refused_because', ['reason' => $refusedReason]) }}</div>@endif
                        <a href="{{ route('com.mine') }}" class="btn btn-outline-primary">{{ trans('lang.cm_my') }}</a>
                    @elseif ($myInterest)
                        <h5 class="spd-ev-h">{{ trans('lang.cm_you_are_interested') }}</h5>
                        <ul class="list-unstyled cm-facts mb-2" id="cm_my_interest">
                            @if (is_numeric($myInterest['price'] ?? null))<li><span>{{ trans('lang.cm_your_price') }}</span><span>{{ Shop::amount($myInterest['price'], $cur, $cd) }}</span></li>@endif
                            @if (is_numeric($myInterest['quantity'] ?? null))<li><span>{{ trans('lang.cm_quantity') }}</span><span>{{ Shop::qty($myInterest['quantity']) }} {{ $c['unit'] ?? '' }}</span></li>@endif
                            @if (!empty($myInterest['message']))<li><span>{{ trans('lang.cm_message') }}</span><span>{{ $myInterest['message'] }}</span></li>@endif
                        </ul>
                        <p class="small text-muted mb-0">{{ trans('lang.cm_interest_after') }}</p>
                    @elseif ($docState === null)
                        <h5 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h5>
                        <p class="text-muted">{{ trans('lang.cm_sign_in_help') }}</p>
                        <a href="{{ route('login') }}" class="btn btn-primary" id="cm_sign_in">{{ trans('lang.cm_sign_in') }}</a>
                    @elseif ($docState !== 'approved')
                        <h5 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h5>
                        <p class="text-muted" id="cm_docs_needed">{{ $docState === 'pending' ? trans('lang.cm_docs_waiting') : trans('lang.cm_docs_needed') }}</p>
                        <a href="{{ route('com.documents') }}" class="btn btn-outline-primary">{{ trans('lang.cm_docs_title') }}</a>
                    @else
                        <form method="POST" action="{{ route('com.interest', $c['id']) }}" id="cm_interest_form">@csrf
                            <h5 class="spd-ev-h">{{ trans('lang.cm_interested_q') }}</h5>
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
                            <button type="submit" class="btn btn-primary btn-block" id="cm_interest_send">{{ trans('lang.cm_interest_button') }}</button>
                            <p class="small text-muted mt-2 mb-0">{{ trans('lang.cm_interest_help') }}</p>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
