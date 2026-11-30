@include('layouts.app')
@include('layouts.header')
{{-- F5: the customer's ticket orders, newest first. --}}
@php
    use App\Services\EventShop;
    $money = function ($v, $cur) use ($currencies) { return isset($currencies[$cur]) ? formatCurrency($v, $currencies[$cur]) : number_format((float)$v, EventShop::decimals($cur)) . ' ' . $cur; };
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-4">{{ trans('lang.event_my_tickets') }}</h3>
        @forelse ($orders as $o)
            @php $ev = $o['event'] ?? []; $cur = (string)($o['currency'] ?? ''); $st = (string)($o['status'] ?? ''); @endphp
            <div class="card p-3 mb-3 event-order" id="order_{{ $o['id'] }}">
                <div class="d-flex align-items-center">
                    @if (!empty($ev['image']))<img src="{{ $ev['image'] }}" alt="" style="width:90px;height:64px;object-fit:cover;border-radius:6px" class="mr-3">@endif
                    <div class="flex-grow-1">
                        <div class="font-weight-bold">{{ $o['eventTitle'] ?? ($ev['title'] ?? '') }}</div>
                        <div class="text-muted small">{{ EventShop::localDate($ev['startAt'] ?? null, $ev['timezone'] ?? null) }} · {{ $ev['venueName'] ?? '' }}</div>
                        <div class="small">{{ (int)($o['quantity'] ?? 0) }} {{ trans('lang.event_tickets_word') }} · {{ $money($o['total'] ?? 0, $cur) }}
                            <span class="badge {{ $st === 'paid' ? 'badge-success' : 'badge-info' }} ml-1">{{ in_array($st, ['paid', 'refunded', 'canceled'], true) ? trans('lang.event_order_' . $st) : $st }}</span>
                            @if (($ev['status'] ?? '') === 'canceled')<span class="badge badge-dark ml-1">{{ trans('lang.event_state_canceled') }}</span>@endif
                            @if (($ev['status'] ?? '') === 'postponed')<span class="badge badge-info ml-1">{{ trans('lang.event_state_postponed') }}</span>@endif
                        </div>
                    </div>
                    <a href="{{ route('my-tickets.order', $o['id']) }}" class="btn btn-primary">{{ trans('lang.event_see_tickets') }}</a>
                </div>
            </div>
        @empty
            <div class="bg-white rounded shadow-sm text-center p-5">
                <p class="text-muted mb-3">{{ trans('lang.event_no_tickets') }}</p>
                <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.event_back_to_events') }}</a>
            </div>
        @endforelse
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
