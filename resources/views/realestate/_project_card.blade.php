{{-- Real Estate RE6: one project card (the Event cards' look, events._styles): photo, status, place, progress, the units
     still available and the lowest price. Needs $p (RealEstateProjectShop::publicFields + units) and $currencies. --}}
@php
    $pcur = strtoupper((string)($p['currency'] ?? ''));
    $plink = route('re.project', $p['id']);
    $pfrom = $p['units']['from'] !== null ? \App\Services\RealEstateShop::price($p['units']['from'], $currencies[$pcur] ?? [], $pcur) : '';
@endphp
<div class="col-lg-3 col-md-4 col-sm-6 pro-list re-card re-project-card" data-region="{{ $p['regionId'] }}" id="prj_{{ $p['id'] }}">
    <div class="spd-ev-card">
        <a href="{{ $plink }}" class="spd-ev-img">
            <img alt="" src="{{ $p['photos'][0] ?? '' }}" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'">
            <span class="spd-ev-pill"><span class="badge badge-{{ $p['status'] === 'completed' ? 'primary' : 'info' }}">{{ trans('lang.rps_status_' . $p['status']) }}</span>
                @if ($p['units']['available'] > 0)<span class="badge badge-success">{{ trans('lang.rps_presale') }}</span>@endif</span>
        </a>
        <div class="spd-ev-body">
            <h6 class="spd-ev-title"><a href="{{ $plink }}">{{ $p['title'] }}</a></h6>
            <div class="spd-ev-meta"><i class="fa fa-map-marker"></i> {{ $p['city'] }}</div>
            <div class="progress my-1" style="height:6px"><div class="progress-bar" style="width:{{ $p['progress'] }}%;background:var(--ev-accent)"></div></div>
            <div class="spd-ev-meta small">{{ trans('lang.rps_progress_n', ['n' => $p['progress']]) }}@if ($p['expectedEnd'] !== '') · {{ trans('lang.rps_expected', ['date' => \DateTimeImmutable::createFromFormat('!Y-m-d', $p['expectedEnd'])->format('M Y')]) }}@endif</div>
            <div class="spd-ev-foot">
                <span class="spd-ev-price">
                    @if ($p['units']['available'] > 0)<small>{{ trans('lang.rps_units_left', ['n' => $p['units']['available']]) }}</small>@if ($pfrom !== '')<strong>{{ trans('lang.rps_from', ['price' => $pfrom]) }}</strong>@endif
                    @elseif ($p['units']['total'] > 0)<small>{{ trans('lang.rps_all_reserved') }}</small>@endif
                </span>
                <a href="{{ $plink }}" class="spd-ev-btn">{{ trans('lang.re_view') }}</a>
            </div>
        </div>
    </div>
</div>
