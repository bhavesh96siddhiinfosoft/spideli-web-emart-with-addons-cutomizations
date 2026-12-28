@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Car Rental: My car rentals (the customer's bookings, the latest pick-up first), each with its state. --}}
@php
    use App\Services\RentalShop as Shop;
    $cls = ['requested' => 'warning', 'accepted' => 'primary', 'refused' => 'secondary', 'expired' => 'secondary', 'cancelled' => 'secondary', 'picked_up' => 'info',
        'returned' => 'info', 'disputed' => 'danger', 'completed' => 'success'];
    $money = function ($v, $cur) use ($currencies) { $cur = strtoupper((string)$cur); return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
@endphp
<style>.rmw-row { background: #fff; border: 1px solid #eef0f3; border-radius: 14px; padding: 16px 18px; margin-bottom: 12px; display: block; color: inherit; } .rmw-row:hover { text-decoration: none; border-color: var(--ev-accent); }</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:900px">
        <h3 class="font-weight-bold mb-3">{{ trans('lang.rmw_my_rentals') }}</h3>
        @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
        @if (session('rmw_error'))<div class="alert alert-danger">{{ session('rmw_error') }}</div>@endif
        <div id="rmw_bookings">
            @forelse ($rows as $id => $b)
                @php $st = Shop::state($b); $zone = Shop::zone((string)($b['regionId'] ?? '')); @endphp
                <a class="rmw-row" href="{{ route('rmw.booking', $id) }}">
                    <div class="d-flex justify-content-between flex-wrap" style="gap:8px">
                        <div><strong>{{ $b['vehicleName'] ?? '' }}</strong>
                            <div class="small text-muted">{{ Shop::when($b['startAt'] ?? null, $zone) }} → {{ Shop::when($b['endAt'] ?? null, $zone) }} · {{ $id }}</div></div>
                        <div class="text-right"><span class="badge badge-{{ $cls[$st] ?? 'secondary' }}">{{ trans('lang.rmw_state_' . $st) }}</span>
                            <div class="small text-muted">{{ $money($b['total'] ?? 0, $b['currency'] ?? '') }}</div></div>
                    </div>
                </a>
            @empty
                <p class="text-muted text-center py-5" id="rmw_no_bookings">{{ trans('lang.rmw_no_bookings') }}</p>
            @endforelse
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
