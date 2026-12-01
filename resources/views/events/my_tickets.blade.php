@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- F5: the customer's ticket orders, newest first, each as a card leading to its tickets. --}}
@php
    use App\Services\EventShop;
    $money = function ($v, $cur) use ($currencies) { return isset($currencies[$cur]) ? formatCurrency($v, $currencies[$cur]) : number_format((float)$v, EventShop::decimals($cur)) . ' ' . $cur; };
@endphp
<div class="siddhi-popular" style="background:#f5f6f8">
    <div class="container py-5">
        <div class="title d-flex align-items-center mb-4"><h3 class="font-weight-bold mb-0">{{ trans('lang.event_my_tickets') }}</h3></div>
        @forelse ($orders as $o)
            @php $ev = $o['event'] ?? []; $cur = (string)($o['currency'] ?? ''); $st = (string)($o['status'] ?? ''); $tz = $ev['timezone'] ?? null;
                 $valid = count(array_filter($o['tickets'] ?? [], function ($t) { return ($t['status'] ?? '') === 'valid'; })); @endphp
            <div class="spd-ev-ticket event-order" id="order_{{ $o['id'] }}">
                <div class="main d-flex flex-wrap align-items-center">
                    @if (!empty($ev['image']))<img src="{{ $ev['image'] }}" alt="" style="width:130px;height:86px;object-fit:cover;border-radius:12px" class="mr-4 mb-2">@endif
                    <div class="flex-grow-1 mb-2">
                        @if (!empty($ev['categoryName']))<span class="spd-ev-cat">{{ $ev['categoryName'] }}</span>@endif
                        <h5 class="mb-1">{{ $o['eventTitle'] ?? ($ev['title'] ?? '') }}</h5>
                        <div class="small text-muted"><i class="fa fa-calendar mr-1"></i>{{ EventShop::localDate($ev['startAt'] ?? null, $tz) }} &nbsp; <i class="fa fa-map-marker mr-1"></i>{{ $ev['venueName'] ?? '' }}</div>
                        <div class="small mt-1"><i class="fa fa-ticket mr-1"></i>{{ implode(', ', array_map(function ($it) { return (int)($it['quantity'] ?? 0) . ' × ' . ($it['name'] ?? ''); }, (array)($o['items'] ?? []))) ?: ((int)($o['quantity'] ?? 0) . ' ' . trans('lang.event_tickets_word')) }}</div>
                        <div class="mt-2">
                            <span class="badge {{ $st === 'paid' ? 'badge-success' : 'badge-info' }}">{{ in_array($st, ['paid', 'refunded', 'canceled'], true) ? trans('lang.event_order_' . $st) : $st }}</span>
                            @if (($ev['status'] ?? '') === 'canceled')<span class="badge badge-dark ml-1">{{ trans('lang.event_state_canceled') }}</span>@endif
                            @if (($ev['status'] ?? '') === 'postponed')<span class="badge badge-info ml-1">{{ trans('lang.event_state_postponed') }}</span>@endif
                            @if ($st === 'paid')<span class="small text-muted ml-2">{{ trans('lang.event_valid_n', ['n' => $valid, 'total' => count($o['tickets'] ?? [])]) }}</span>@endif
                        </div>
                    </div>
                </div>
                <div class="stub d-flex flex-column justify-content-center">
                    <small class="text-muted">{{ trans('lang.event_total') }}</small>
                    <div class="font-weight-bold mb-2" style="font-size:18px">{{ $money($o['total'] ?? 0, $cur) }}</div>
                    <a href="{{ route('my-tickets.order', $o['id']) }}" class="spd-ev-btn d-inline-block">{{ trans('lang.event_see_tickets') }}</a>
                </div>
            </div>
        @empty
            <div class="spd-ev-panel text-center p-5">
                <img src="{{ asset('img/event_placeholder.png') }}" alt="" style="width:140px">
                <p class="text-muted my-3">{{ trans('lang.event_no_tickets') }}</p>
                <a href="{{ url('/') }}" class="spd-ev-btn d-inline-block">{{ trans('lang.event_back_to_events') }}</a>
            </div>
        @endforelse
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
