@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate, the paid estimate (user, 9 Dec): the client chooses the agency (its price). Only the agencies of the
     section approved by the admin and with an estimate price are listed. --}}
@php use App\Services\RealEstateShop; @endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-1">{{ trans('lang.re_est_title') }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.re_est_intro') }}</p>
        @if ($error)<div class="alert alert-danger" id="re_error">{{ $error }}</div>@endif
        <div class="row">
            @forelse ($agencies as $a)
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="spd-ev-panel h-100 d-flex flex-column re-est-agency" id="agency_{{ $a['id'] }}">
                        <div class="d-flex align-items-center mb-2">
                            @if ($a['logo'] !== '')<img src="{{ $a['logo'] }}" alt="" style="width:52px;height:52px;object-fit:cover;border-radius:10px" class="mr-2">@endif
                            <div><h6 class="font-weight-bold mb-0">{{ $a['name'] }} @if ($a['verified'])<i class="fa fa-check-circle text-success" title="{{ trans('lang.re_est_verified') }}"></i>@endif</h6>
                                <div class="small text-muted">{{ implode(', ', array_unique(array_filter([$a['city'], $a['regionName']], 'strlen'), SORT_STRING | SORT_FLAG_CASE)) }}</div></div>
                        </div>
                        <div class="mb-3"><span class="small text-muted">{{ trans('lang.re_est_price') }}</span>
                            <div class="font-weight-bold" style="font-size:20px">{{ RealEstateShop::price($a['price'], $a['currencyData'], $a['currency']) }}</div></div>
                        <a href="{{ route('re.estimate.show', $a['id']) }}" class="btn btn-primary mt-auto">{{ trans('lang.re_est_choose') }}</a>
                    </div>
                </div>
            @empty
                <div class="col-12 text-center py-5" id="re_no_agencies">
                    <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                    <p class="text-muted mt-3">{{ trans('lang.re_est_no_agency') }}</p>
                    <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.re_browse') }}</a>
                </div>
            @endforelse
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
