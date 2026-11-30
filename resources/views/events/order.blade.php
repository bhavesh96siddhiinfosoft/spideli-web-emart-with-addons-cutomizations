@include('layouts.app')
@include('layouts.header')
{{-- F5: one ticket order with its QR tickets (each QR holds event_tickets/{id}.qrValue, checked at the door). --}}
@php
    use App\Services\EventShop;
    $ev = $order['event'] ?? [];
    $cur = (string)($order['currency'] ?? '');
    $money = function ($v) use ($currencies, $cur) { return isset($currencies[$cur]) ? formatCurrency($v, $currencies[$cur]) : number_format((float)$v, EventShop::decimals($cur)) . ' ' . $cur; };
    $tz = $ev['timezone'] ?? null;
    $st = (string)($order['status'] ?? '');
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        @if ($justBought)
            <div class="alert alert-success" id="event_bought">{{ trans('lang.event_bought', ['n' => (int)($order['quantity'] ?? 0)]) }}</div>
        @endif
        <div class="card p-4 mb-4">
            <div class="d-flex flex-wrap align-items-center">
                @if (!empty($ev['image']))<img src="{{ $ev['image'] }}" alt="" style="width:140px;height:100px;object-fit:cover;border-radius:8px" class="mr-4 mb-2">@endif
                <div class="flex-grow-1 mb-2">
                    <h3 class="font-weight-bold mb-1">{{ $order['eventTitle'] ?? ($ev['title'] ?? '') }}</h3>
                    <div class="text-muted">{{ EventShop::localDate($ev['startAt'] ?? null, $tz) }} · {{ $ev['venueName'] ?? '' }}</div>
                    <div class="mt-1">{{ trans('lang.event_order_no') }} {{ $order['id'] }} · {{ $money($order['total'] ?? 0) }}
                        <span class="badge {{ $st === 'paid' ? 'badge-success' : 'badge-info' }} ml-1">{{ in_array($st, ['paid', 'refunded', 'canceled'], true) ? trans('lang.event_order_' . $st) : $st }}</span></div>
                    @if (($ev['status'] ?? '') === 'canceled')<div class="alert alert-dark mt-2 mb-0 py-2">{{ trans('lang.event_canceled_refunded') }}</div>@endif
                    @if (($ev['status'] ?? '') === 'postponed')<div class="alert alert-info mt-2 mb-0 py-2">{{ trans('lang.event_postponed_valid') }}@if (!empty($ev['statusNote'])) {{ $ev['statusNote'] }}@endif</div>@endif
                </div>
                <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fa fa-print mr-1"></i>{{ trans('lang.event_print') }}</button>
            </div>
        </div>
        <div class="row" id="event_tickets">
            @foreach ($order['tickets'] as $t)
                @php $ts = (string)($t['status'] ?? ''); @endphp
                <div class="col-md-4 mb-4">
                    <div class="card p-4 text-center event-ticket h-100">
                        <div class="font-weight-bold">{{ $t['ticketTypeName'] ?? '' }}</div>
                        <div class="text-muted small mb-3">{{ trans('lang.event_ticket_no') }} {{ $t['id'] }}</div>
                        @if ($ts === 'valid')
                            <div class="event-qr d-flex justify-content-center mb-2" data-qr="{{ $t['qrValue'] ?? '' }}"></div>
                            <div class="small text-muted">{{ trans('lang.event_show_at_door') }}</div>
                        @else
                            <div class="py-4"><span class="badge {{ $ts === 'used' ? 'badge-secondary' : 'badge-dark' }} p-2">{{ trans('lang.event_ticket_' . (in_array($ts, ['used', 'refunded', 'canceled'], true) ? $ts : 'canceled')) }}</span></div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <a href="{{ route('my-tickets') }}">&larr; {{ trans('lang.event_my_tickets') }}</a>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script type="text/javascript">
    $(function () {
        if (typeof QRCode === 'undefined') { return; }
        $('.event-qr').each(function () {
            new QRCode(this, { text: String($(this).data('qr')), width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
        });
    });
</script>
