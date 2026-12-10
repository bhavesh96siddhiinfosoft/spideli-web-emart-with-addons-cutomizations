@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE5: the tenant's leases (waiting for their answer first), with the rents to pay. --}}
@php
    use App\Services\RealEstateRentShop as Rent;
    use App\Services\RealEstateShop;
    $lb = ['pending' => 'warning', 'active' => 'success', 'refused' => 'danger', 'ended' => 'secondary', 'cancelled' => 'secondary'];
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-1">{{ trans('lang.re_my_rentals') }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.re_rentals_help') }}</p>
        @if ($ok)<div class="alert alert-success" id="re_rent_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="re_rent_error">{{ $error }}</div>@endif
        @forelse ($leases as $id => $l)
            @php
                $st = Rent::leaseState($l);
                $cur = strtoupper((string)($l['currency'] ?? ''));
                $money = function ($v) use ($l, $cur) { return RealEstateShop::price($v, $l['currencyData'] ?? [], $cur); };
                $next = null;
                foreach (array_reverse($l['rents'], true) as $r) { if (in_array(Rent::rentState($r), Rent::UNPAID, true)) { $next = $r; break; } }
            @endphp
            <div class="spd-ev-panel mb-3 re-lease" id="lease_{{ $id }}">
                <div class="d-flex flex-wrap align-items-start" style="gap:12px">
                    <div class="flex-grow-1">
                        <div class="mb-1"><span class="badge badge-{{ $lb[$st] }}">{{ trans('lang.re_rent_lease_' . $st) }}</span>
                            @if ($l['late'] > 0)<span class="badge badge-danger">{{ trans('lang.re_rent_n_late', ['n' => $l['late']]) }}</span>@endif</div>
                        <h6 class="font-weight-bold mb-1"><a href="{{ route('re.rentals.show', $id) }}">{{ $l['propertyTitle'] ?? '' }}</a></h6>
                        <div class="small text-muted">{{ trans('lang.re_rent_monthly', ['amount' => $money((float)($l['rent'] ?? 0) + (float)($l['charges'] ?? 0)), 'day' => max(1, min(28, (int)($l['dueDay'] ?? 1)))]) }}</div>
                        @if ($st === 'pending')<div class="small mt-1 text-dark">{{ trans('lang.re_rent_waiting_you') }}</div>@endif
                        @if ($next)<div class="small mt-1 re-next-rent">{{ trans('lang.re_rent_next', ['period' => $next['period'] ?? '', 'amount' => $money($next['amount'] ?? 0)]) }}</div>@endif
                    </div>
                    <div class="ml-auto">
                        @if ($st === 'pending')<a href="{{ route('re.rentals.show', $id) }}" class="btn btn-primary btn-sm">{{ trans('lang.re_rent_review') }}</a>
                        @elseif ($next)<a href="{{ route('re.rent', $next['id']) }}" class="btn btn-primary btn-sm re-pay-next">{{ trans('lang.re_rent_pay_now') }}</a>
                        @else<a href="{{ route('re.rentals.show', $id) }}" class="btn btn-outline-primary btn-sm">{{ trans('lang.re_rent_view') }}</a>@endif
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center py-5" id="re_no_rentals">
                <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                <p class="text-muted mt-3">{{ trans('lang.re_rentals_none') }}</p>
                <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.re_browse') }}</a>
            </div>
        @endforelse
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
