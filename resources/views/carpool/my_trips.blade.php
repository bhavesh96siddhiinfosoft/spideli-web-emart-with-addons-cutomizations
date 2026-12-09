@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool (OF3 a): the customer's bookings (My trips), the coming ones first. Each shows the part of the route, the
     seats, the price, the driver's answer and the money (held / refunded / paid to the driver); an open booking of a ride
     that has not left can be cancelled: refunded in full if at least freeCancelHours before departure (D9). --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\RealEstateShop;
    $badges = ['requested' => 'badge-warning', 'accepted' => 'badge-success', 'refused' => 'badge-danger', 'cancelled' => 'badge-secondary', 'completed' => 'badge-info', 'delivered' => 'badge-info'];
    $kg = function ($v) { return rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.'); };
@endphp
<div class="siddhi-popular">
    <div class="container py-4">
        <h3 class="font-weight-bold mb-3">{{ trans('lang.cp_my_trips') }}</h3>
        @if (session('cp_ok'))<div class="alert alert-success" id="cp_ok">{{ session('cp_ok') }}</div>@endif
        @if (session('cp_error'))<div class="alert alert-danger" id="cp_error">{{ session('cp_error') }}</div>@endif
        @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
        @forelse ($trips as $id => $t)
            @php
                $b = $t['booking'];
                $ride = $t['ride'] ?: [];
                $code = (string)($b['currency'] ?? '');
                $st = array_key_exists($b['status'] ?? '', $badges) ? $b['status'] : 'requested';
                $pay = in_array($b['paymentStatus'] ?? '', ['paid', 'refunded', 'settled'], true) ? $b['paymentStatus'] : '';
                $dep = $ride['departureAt'] ?? ($b['departureAt'] ?? null);
                $section = $sections[(string)($ride['sectionId'] ?? '')] ?? null;
                $canCancel = CarpoolShop::cancellable($b, $ride ?: null);
                $refundNow = $canCancel && CarpoolShop::refundedIfCancelled($ride, $section);
            @endphp
            <div class="spd-ev-panel mb-3 cp-trip" id="trip_{{ $id }}">
                <div class="d-flex justify-content-between flex-wrap" style="gap:10px">
                    <div>
                        <div class="small text-muted">{{ CarpoolShop::display($dep) }}</div>
                        <div class="font-weight-bold" style="font-size:17px">{{ $b['pickup']['name'] ?? '' }} <i class="fa fa-long-arrow-right" style="color:var(--ev-accent)"></i> {{ $b['dropoff']['name'] ?? '' }}</div>
                        @php $isParcel = ($b['kind'] ?? '') === 'parcel'; @endphp
                        <div class="small mt-1">@if ($isParcel)<span class="badge badge-light"><i class="fa fa-cube"></i> {{ trans('lang.cp_parcel_word') }}</span> {{ $kg($b['weightKg'] ?? 0) }} kg · {{ $b['categoryTitle'] ?? '' }}@else{{ trans('lang.cp_seats_n', ['n' => (int)($b['seats'] ?? 0)]) }}@endif · {{ RealEstateShop::price($b['total'] ?? null, $currencies[$code] ?? [], $code) }}
                            @if (!empty($ride['vehicle']['makeName'])) · {{ trim(($ride['vehicle']['makeName'] ?? '') . ' ' . ($ride['vehicle']['modelName'] ?? '')) }}@if ($st === 'accepted' && !empty($ride['vehicle']['plateNumber'])) · <strong>{{ $ride['vehicle']['plateNumber'] }}</strong>@endif @endif</div>
                    </div>
                    <div class="text-right">
                        <span class="badge {{ $badges[$st] }} cp-status">{{ ($b['kind'] ?? '') === 'parcel' && $st === 'requested' ? trans('lang.cp_bstatus_parcel_requested') : trans('lang.cp_bstatus_' . $st) }}</span>
                        @if ($pay !== '')<div class="small mt-1 cp-pay">{{ trans('lang.cp_pay_' . $pay) }}</div>@endif
                        @if ($pay === 'paid' && in_array($st, ['refused', 'cancelled'], true))<div class="small text-muted">{{ trans('lang.cp_pay_pending_refund') }}</div>@endif
                    </div>
                </div>
                {{-- OF3 b (D14): the receiver's code, for the sender to pass on; the traveller types it at delivery --}}
                @if ($isParcel && !empty($codes[$id]))
                    <div class="mt-2 p-2 cp-code-box" style="background:var(--ev-accent-soft);border-radius:10px">
                        <div class="small">{{ trans('lang.cp_parcel_to_receiver', ['name' => $b['receiver']['name'] ?? '']) }}</div>
                        <div class="font-weight-bold" style="font-size:22px;letter-spacing:4px" id="code_{{ $id }}">{{ $codes[$id] }}</div>
                        <div class="small text-muted">{{ trans('lang.cp_parcel_code_help') }}</div>
                    </div>
                @endif
                @if ($canCancel)
                    <form method="POST" action="{{ route('carpool.cancel', $id) }}" class="mt-2 cp-cancel-form" onsubmit="return confirm({{ json_encode(trans($refundNow ? 'lang.cp_cancel_confirm_refund' : 'lang.cp_cancel_confirm_no_refund')) }})">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.cp_cancel_booking') }}</button>
                        <span class="small text-muted ml-2">{{ $refundNow ? trans('lang.cp_cancel_refunded_note') : trans('lang.cp_cancel_not_refunded_note') }}</span>
                    </form>
                @endif
            </div>
        @empty
            <div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_no_trips">{{ trans('lang.cp_no_trips') }}</div>
        @endforelse
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
