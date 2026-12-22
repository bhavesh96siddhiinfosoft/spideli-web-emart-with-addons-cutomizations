@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Travel: My tickets (the customer's bus tickets, the latest departure first), each with its state. --}}
@php
    use App\Services\TravelShop as Shop;
    $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    $cls = ['booked' => 'primary', 'boarded' => 'success', 'open' => 'warning', 'expired' => 'secondary', 'refunded' => 'dark'];
    $money = function ($v, $cur) use ($currencies) { $cur = strtoupper((string)$cur); return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
@endphp
<style>.trw-row { background: #fff; border: 1px solid #eef0f3; border-radius: 14px; padding: 16px 18px; margin-bottom: 12px; display: block; color: inherit; } .trw-row:hover { text-decoration: none; border-color: var(--ev-accent); }</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:900px">
        <h3 class="font-weight-bold mb-3">{{ trans('lang.trw_my_tickets') }}</h3>
        @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
        @if (session('trw_error'))<div class="alert alert-danger">{{ session('trw_error') }}</div>@endif
        <div id="trw_trips">
            @forelse ($rows as $code => $b)
                @php $st = Shop::state($b, $now); $missed = Shop::missed($b, $now); @endphp
                <a class="trw-row" href="{{ route('trw.trip', $code) }}">
                    <div class="d-flex justify-content-between flex-wrap" style="gap:8px">
                        <div><strong>{{ Shop::place($b['from'] ?? []) }} → {{ Shop::place($b['to'] ?? []) }}</strong>
                            <div class="small text-muted">{{ $b['departureDate'] ?? '' }} {{ $b['departureTime'] ?? '' }} · {{ $b['companyName'] ?? '' }} · {{ $code }}</div></div>
                        <div class="text-right"><span class="badge badge-{{ $cls[$st] ?? 'secondary' }}">{{ trans('lang.trw_state_' . ($missed ? 'missed' : $st)) }}</span>
                            <div class="small text-muted">{{ trans('lang.trw_n_passengers', ['n' => count((array)($b['passengers'] ?? []))]) }} · {{ $money($b['amount'] ?? 0, $b['currency'] ?? '') }}</div></div>
                    </div>
                </a>
            @empty
                <p class="text-muted text-center py-5" id="trw_no_trips">{{ trans('lang.trw_no_tickets') }}</p>
            @endforelse
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
