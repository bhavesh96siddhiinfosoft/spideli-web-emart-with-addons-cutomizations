@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE6: a construction project on spideli.com (D35: title, place, description, photos, overall progress,
     expected completion, status and the pre-sale units; never the budget, spending, notes or updates). A signed-in customer
     asks to reserve an available unit (D34); nothing is paid here (D19). --}}
@php
    use App\Services\RealEstateShop;
    use App\Services\RealEstateProjectShop as PS;
    $p = $project;
    $money = function ($v, $code = null) use ($currencyData, $currency) { return RealEstateShop::price($v, $currencyData, $code ?: $currency); };
    $open = $p['status'] === 'active';
    $available = array_filter($units, function ($u) { return PS::unitState($u) === 'available'; });
    $ub = ['available' => 'success', 'reserved' => 'warning', 'sold' => 'secondary'];
@endphp
<style>
    .re-gallery-main img { width: 100%; height: 420px; object-fit: cover; border-radius: 16px; }
    .re-thumbs { display: flex; flex-wrap: wrap; margin-top: 10px; }
    .re-thumbs img { width: 84px; height: 64px; object-fit: cover; border-radius: 8px; margin: 0 8px 8px 0; cursor: pointer; opacity: .8; }
    .re-thumbs img.on { opacity: 1; outline: 2px solid var(--ev-accent); }
    @media (max-width: 575px) { .re-gallery-main img { height: 260px; } }
</style>
<div class="product-detail-page pt-5 mb-5 realestate-detail-page" style="background:#f8f9fb">
    <div class="container position-relative pb-4">
        @if ($error)<div class="alert alert-danger" id="re_error">{{ $error }}</div>@endif
        <div class="row mb-4">
            <div class="col-lg-7 mb-4 mb-lg-0">
                <div class="re-gallery-main"><img id="re_main_photo" src="{{ $p['photos'][0] ?? '' }}" alt="" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'"></div>
                @if (count($p['photos']) > 1)
                    <div class="re-thumbs">@foreach ($p['photos'] as $i => $ph)<img src="{{ $ph }}" alt="" class="{{ $i === 0 ? 'on' : '' }}" data-src="{{ $ph }}">@endforeach</div>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="spd-ev-panel h-100 d-flex flex-column">
                    <div class="mb-2"><span class="badge badge-{{ $p['status'] === 'completed' ? 'primary' : 'info' }}" id="rps_status">{{ trans('lang.rps_status_' . $p['status']) }}</span></div>
                    <h2 class="font-weight-bold mb-3" id="rps_title" style="font-size:26px">{{ $p['title'] }}</h2>
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-map-marker"></i></span>
                        <span><span class="lb">{{ trans('lang.re_where') }}</span><span class="vl">{{ trim($p['address'] . ($p['address'] !== '' && $p['city'] !== '' ? ', ' : '') . $p['city']) }}</span></span></div>
                    <div class="spd-ev-row"><span class="ic"><i class="fa {{ $manager['kind'] === 'agency' ? 'fa-building' : 'fa-user' }}"></i></span>
                        <span><span class="lb">{{ trans('lang.rps_by_' . $manager['kind']) }}</span>
                            <span class="vl" id="rps_manager">{{ $manager['name'] !== '' ? $manager['name'] : trans('lang.re_owner') }}
                                @if ($manager['verified'])<i class="fa fa-check-circle" style="color:#0FBF00" title="{{ trans('lang.re_verified') }}"></i>@endif</span></span></div>
                    <div class="mt-auto" id="rps_progress">
                        <div class="d-flex justify-content-between small"><strong>{{ trans('lang.rps_progress_n', ['n' => $p['progress']]) }}</strong>
                            @if ($p['expectedEnd'] !== '')<span>{{ trans('lang.rps_expected', ['date' => \DateTimeImmutable::createFromFormat('!Y-m-d', $p['expectedEnd'])->format('d M Y')]) }}</span>@endif</div>
                        <div class="progress mt-1 mb-3" style="height:10px"><div class="progress-bar" style="width:{{ $p['progress'] }}%;background:var(--ev-accent)"></div></div>
                        @if ($open && $available)<a href="#reserve" class="spd-ev-buy">{{ trans('lang.rps_reserve_cta') }}</a>@endif
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-lg-8">
                @if ($p['description'] !== '')
                    <div class="spd-ev-panel mb-4">
                        <h4 class="spd-ev-h"><i class="fa fa-align-left"></i>{{ trans('lang.re_description') }}</h4>
                        <div class="spd-ev-text" style="white-space:pre-line">{{ $p['description'] }}</div>
                    </div>
                @endif
                <div class="spd-ev-panel mb-4">
                    <h4 class="spd-ev-h"><i class="fa fa-th-large"></i>{{ trans('lang.rps_units') }}</h4>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0" id="rps_units">
                            <thead><tr><th>{{ trans('lang.rps_unit') }}</th><th>{{ trans('lang.re_type') }}</th><th>{{ trans('lang.re_area') }}</th><th>{{ trans('lang.re_bedrooms') }}</th><th>{{ trans('lang.re_sale_price') }}</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($units as $uid => $u)
                                @php $us = PS::unitState($u); @endphp
                                <tr id="unit_{{ $uid }}"><td>{{ $u['title'] ?? '' }}</td><td>{{ RealEstateShop::typeName($types[$u['typeId'] ?? ''] ?? null) }}</td>
                                    <td>{{ is_numeric($u['area'] ?? null) ? $u['area'] . ' m²' : '' }}</td><td>{{ is_numeric($u['bedrooms'] ?? null) ? (int)$u['bedrooms'] : '' }}</td>
                                    <td>{{ $money($u['price'] ?? null, strtoupper((string)($u['currency'] ?? '')) ?: null) }}</td><td><span class="badge badge-{{ $ub[$us] }}">{{ trans('lang.rps_unit_' . $us) }}</span></td></tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">{{ trans('lang.rps_no_units') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="spd-ev-panel mb-4" id="reserve">
                    <h4 class="spd-ev-h"><i class="fa fa-bookmark"></i>{{ trans('lang.rps_reserve_title') }}</h4>
                    @if (!$open)
                        <p class="text-muted mb-0" id="rps_closed">{{ trans('lang.rps_closed') }}</p>
                    @elseif (!$available)
                        <p class="text-muted mb-0" id="rps_none_left">{{ trans('lang.rps_all_reserved') }}</p>
                    @else
                        @guest
                            <p class="text-muted">{{ trans('lang.rps_sign_in') }}</p>
                            <a href="{{ route('login') }}" class="spd-ev-buy">{{ trans('lang.re_sign_in') }}</a>
                        @else
                            <form method="POST" action="{{ route('re.reserve', $p['id']) }}" id="rpsReserveForm">
                                @csrf
                                <label class="small text-muted mb-1" for="rps_unit">{{ trans('lang.rps_unit') }}</label>
                                <select id="rps_unit" name="unitId" class="form-control mb-2" required>
                                    <option value="">{{ trans('lang.rps_choose_unit') }}</option>
                                    @foreach ($available as $uid => $u)<option value="{{ $uid }}" {{ old('unitId') === $uid ? 'selected' : '' }}>{{ ($u['title'] ?? '') . ' - ' . $money($u['price'] ?? null, strtoupper((string)($u['currency'] ?? '')) ?: null) }}</option>@endforeach
                                </select>
                                <label class="small text-muted mb-1" for="rps_message">{{ trans('lang.re_message') }}</label>
                                <textarea id="rps_message" name="message" rows="4" maxlength="1000" class="form-control">{{ old('message') }}</textarea>
                                <button type="submit" class="spd-ev-buy mt-3" id="rpsSendBtn">{{ trans('lang.rps_send') }}</button>
                                <p class="text-muted small mt-2 mb-0">{{ trans('lang.rps_note') }}</p>
                            </form>
                        @endguest
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(function () {
        $(document).on('click', '.re-thumbs img', function () {
            $('#re_main_photo').attr('src', $(this).data('src'));
            $('.re-thumbs img').removeClass('on');
            $(this).addClass('on');
        });
        $('#rpsReserveForm').on('submit', function () { $('#rpsSendBtn').prop('disabled', true); });
    });
</script>
