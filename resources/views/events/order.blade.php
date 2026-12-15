@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- F5: one ticket order with its tickets, each like a printed ticket: "Event - Ticket type", the date, the venue, the
     holder, the ticket number and price, and on the stub the QR code (event_tickets/{id}.qrValue) with the ticket's
     code, which the door can also type. --}}
@php
    use App\Services\EventShop;
    $ev = $order['event'] ?? [];
    $cur = (string)($order['currency'] ?? '');
    $money = function ($v) use ($currencies, $cur) { return isset($currencies[$cur]) ? formatCurrency($v, $currencies[$cur]) : number_format((float)$v, EventShop::decimals($cur)) . ' ' . $cur; };
    $tz = $ev['timezone'] ?? null;
    $st = (string)($order['status'] ?? '');
    $title = (string)($order['eventTitle'] ?? ($ev['title'] ?? ''));
    $when = EventShop::localDate($ev['startAt'] ?? null, $tz, 'D d M Y');
    $time = EventShop::localDate($ev['startAt'] ?? null, $tz, 'H:i');
    if (($ev['endAt'] ?? null) instanceof DateTimeInterface) {
        $time .= ' – ' . EventShop::localDate($ev['endAt'], $tz, 'H:i');
    }
@endphp
<div class="siddhi-popular" style="background:#f5f6f8">
    <div class="container py-5">
        @if ($justBought)
            <div class="alert alert-success d-flex align-items-center no-print" id="event_bought"><i class="fa fa-check-circle mr-2" style="font-size:20px"></i>{{ trans('lang.event_bought', ['n' => (int)($order['quantity'] ?? 0)]) }}</div>
        @endif

        <div class="spd-ev-panel mb-4">
            <div class="d-flex flex-wrap align-items-center">
                @if (!empty($ev['image']))<img src="{{ $ev['image'] }}" alt="" style="width:150px;height:96px;object-fit:cover;border-radius:12px" class="mr-4 mb-2">@endif
                <div class="flex-grow-1 mb-2">
                    @if (!empty($ev['categoryName']))<span class="spd-ev-cat">{{ $ev['categoryName'] }}</span>@endif
                    <h3 class="font-weight-bold mb-1">{{ $title }}</h3>
                    <div class="text-muted"><i class="fa fa-calendar mr-1"></i>{{ $when }}, {{ $time }} &nbsp; <i class="fa fa-map-marker mr-1"></i>{{ $ev['venueName'] ?? '' }}</div>
                    <div class="mt-2">{{ trans('lang.event_order_no') }} <strong>{{ $order['id'] }}</strong> · {{ (int)($order['quantity'] ?? 0) }} {{ trans('lang.event_tickets_word') }} · <strong>{{ $money($order['total'] ?? 0) }}</strong>
                        <span class="badge {{ $st === 'paid' ? 'badge-success' : 'badge-info' }} ml-1">{{ in_array($st, ['paid', 'refunded', 'canceled'], true) ? trans('lang.event_order_' . $st) : $st }}</span></div>
                    @if (($ev['status'] ?? '') === 'canceled')<div class="alert alert-dark mt-2 mb-0 py-2">{{ trans('lang.event_canceled_refunded') }}</div>@endif
                    @if (($ev['status'] ?? '') === 'postponed')<div class="alert alert-info mt-2 mb-0 py-2">{{ trans('lang.event_postponed_valid') }}@if (!empty($ev['statusNote'])) {{ $ev['statusNote'] }}@endif</div>@endif
                </div>
                <div class="no-print">
                    <button type="button" class="btn btn-outline-primary mb-2" onclick="window.print()"><i class="fa fa-print mr-1"></i>{{ trans('lang.event_print') }}</button>
                    @if (!empty($ev['id']))<a href="{{ route('events.show', $ev['id']) }}" class="btn btn-link mb-2">{{ trans('lang.event_see_event') }}</a>@endif
                </div>
            </div>
        </div>

        <div id="event_tickets">
            @foreach ($order['tickets'] as $i => $t)
                @php $ts = (string)($t['status'] ?? ''); @endphp
                <div class="spd-ev-ticket event-ticket {{ $ts === 'valid' ? '' : 'done' }}">
                    <div class="main">
                        <div class="small text-muted mb-1">{{ trans('lang.event_ticket_n_of', ['n' => $i + 1, 'total' => count($order['tickets'])]) }}</div>
                        <h5 class="event-ticket-title">{{ $title }} - {{ $t['ticketTypeName'] ?? '' }}</h5>
                        <div class="kv">
                            <div><small>{{ trans('lang.event_ticket_date') }}</small><span>{{ $when }}</span></div>
                            <div><small>{{ trans('lang.event_ticket_time') }}</small><span>{{ $time }}</span></div>
                            <div><small>{{ trans('lang.event_ticket_venue') }}</small><span>{{ $ev['venueName'] ?? '' }}</span></div>
                            <div><small>{{ trans('lang.event_ticket_holder') }}</small><span>{{ $t['holderName'] ?? '' }}</span></div>
                            <div><small>{{ trans('lang.event_ticket_kind') }}</small><span>{{ $t['ticketTypeName'] ?? '' }} · {{ $money($t['price'] ?? 0) }}</span></div>
                            <div><small>{{ trans('lang.event_ticket_number') }}</small><span>{{ $t['id'] }}</span></div>
                        </div>
                    </div>
                    <div class="stub">
                        @if ($ts === 'valid')
                            <div class="event-qr d-flex justify-content-center" data-qr="{{ $t['qrValue'] ?? '' }}"></div>
                            <div class="code">{{ $t['code'] ?? '' }}</div>
                            <div class="small text-muted">{{ trans('lang.event_show_at_door') }}</div>
                        @else
                            <span class="spd-ev-stamp {{ $ts === 'used' ? 'text-secondary' : 'text-dark' }}">{{ trans('lang.event_ticket_' . (in_array($ts, ['used', 'refunded', 'canceled'], true) ? $ts : 'canceled')) }}</span>
                            @if ($ts === 'used' && ($t['usedAt'] ?? null) instanceof DateTimeInterface)<div class="small text-muted mt-2">{{ EventShop::localDate($t['usedAt'], $tz, 'd M Y, H:i') }}</div>@endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="spideli-receipt-signature"></div>{{-- F65: Spideli's signature --}}
        <a href="{{ route('my-tickets') }}" class="no-print">&larr; {{ trans('lang.event_my_tickets') }}</a>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script type="text/javascript">
    $(function () {
        if (typeof QRCode === 'undefined') { return; }
        $('.event-qr').each(function () {
            new QRCode(this, { text: String($(this).data('qr')), width: 160, height: 160, correctLevel: QRCode.CorrectLevel.M });
        });
    });
</script>
@include('partials.receipt_signature')   {{-- F65 --}}
