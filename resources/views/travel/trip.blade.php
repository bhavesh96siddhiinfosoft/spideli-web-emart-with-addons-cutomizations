@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Travel: one ticket (T14, as the event tickets: its QR code holds the ticket code the company's operator scans or types at
     boarding, T11). Its passengers and their numbers, its validity (T10), its changes. A ticket to come can be cancelled (no
     refund: it stays to rebook until the end of its validity), rebooked, or moved to another departure of the route (T12). --}}
@php
    use App\Services\TravelShop as Shop;
    $cur = strtoupper((string)($b['currency'] ?? ''));
    $money = function ($v) use ($cur, $currencies) { return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
    $cls = ['booked' => 'primary', 'boarded' => 'success', 'open' => 'warning', 'expired' => 'secondary', 'refunded' => 'dark'];
    $canMove = in_array($state, ['booked', 'open'], true);
@endphp
<style>
    .trw-ticket { background: #fff; border: 1px solid #eef0f3; border-radius: 18px; overflow: hidden; }
    .trw-ticket .head { background: var(--ev-accent); color: #fff; padding: 16px 20px; }
    .trw-ticket .body { padding: 20px; }
    .trw-qr { display: inline-block; padding: 10px; background: #fff; border: 1px solid #eef0f3; border-radius: 12px; }
    /* Print = the ticket only (user, 22 Dec): no site header (the narrow-screen one is a .d-none block the theme shows), messages,
       links or buttons. The layout closes <body> early, so the page's blocks are direct children of body. The QR stays beside the
       passengers and the coloured band prints even without "Background graphics". */
    @media print {
        @page { size: A4 portrait; margin: 12mm; }
        html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        body > *:not(.siddhi-popular), .siddhi-popular > .container > *:not(#trw_ticket), .no-print { display: none !important; }
        .siddhi-popular, .siddhi-popular > .container { margin: 0 !important; padding: 0 !important; max-width: none !important; width: 100% !important; }
        #trw_ticket { margin: 0 !important; border: 1px solid #d1d5db; break-inside: avoid; page-break-inside: avoid; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        #trw_ticket .head { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        #trw_ticket .body > .row { display: flex !important; flex-wrap: nowrap !important; }
        #trw_ticket .col-md-7 { flex: 0 0 62% !important; max-width: 62% !important; }
        #trw_ticket .col-md-5 { flex: 0 0 38% !important; max-width: 38% !important; }
    }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:820px">
        <a href="{{ route('trw.trips') }}" class="small no-print">&larr; {{ trans('lang.trw_my_tickets') }}</a>
        @if ($ok)<div class="alert alert-success mt-2" id="trw_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger mt-2" id="trw_error">{{ $error }}</div>@endif
        <div class="trw-ticket mt-2" id="trw_ticket">
            <div class="head d-flex justify-content-between align-items-center flex-wrap" style="gap:8px">
                <div><div class="small">{{ $b['companyName'] ?? '' }}</div><h4 class="mb-0 font-weight-bold">{{ Shop::place($b['from'] ?? []) }} → {{ Shop::place($b['to'] ?? []) }}</h4></div>
                <span class="badge badge-light px-3 py-2" id="trw_state">{{ trans('lang.trw_state_' . ($missed ? 'missed' : $state)) }}</span>
            </div>
            <div class="body">
                <div class="row">
                    <div class="col-md-7">
                        <div class="small text-muted">{{ trans('lang.trw_departure') }}</div>
                        <div class="font-weight-bold {{ $state === 'booked' && !$missed ? 'mb-0' : 'mb-2' }}" style="font-size:18px">{{ $b['departureDate'] ?? '' }} · {{ $b['departureTime'] ?? '' }}</div>
                        {{-- user, 22 Dec: the ticket is for the departure booked; the validity period (T10, T12, T13) is the time to change or rebook it --}}
                        @if ($state === 'booked' && !$missed)
                            @php $depDay = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($b['departureDate'] ?? '')); @endphp
                            <div class="small text-success mb-2" id="trw_valid_for"><i class="fa fa-check-circle"></i> {{ trans('lang.trw_valid_for', ['date' => $depDay ? $depDay->format('d M Y') : ($b['departureDate'] ?? ''), 'time' => $b['departureTime'] ?? '']) }}</div>
                        @endif
                        <div class="small text-muted">{{ trans('lang.trw_class') }}</div><div class="mb-2">{{ $b['className'] ?? '' }}</div>
                        <table class="table table-sm mb-2" id="trw_passengers">
                            <thead><tr><th>{{ trans('lang.trw_number') }}</th><th>{{ trans('lang.trw_passenger_name') }}</th></tr></thead>
                            <tbody>@foreach ((array)($b['passengers'] ?? []) as $p)<tr><td><strong>{{ $p['number'] ?? '' }}</strong></td><td>{{ $p['name'] ?? '' }}</td></tr>@endforeach</tbody>
                        </table>
                        <div class="small text-muted">{{ trans('lang.trw_paid') }}: {{ $money($b['paidTotal'] ?? $b['amount'] ?? 0) }}@if ($state === 'refunded') · {{ trans('lang.trw_refunded', ['amount' => $money($b['refunded'] ?? 0)]) }}@endif</div>
                        @if (in_array($state, ['booked', 'open'], true) && ($b['validUntil'] ?? null) instanceof DateTimeInterface)<div class="small text-muted" id="trw_change_until">{{ trans('lang.trw_change_until', ['date' => Shop::display($b['validUntil'], 'd M Y')]) }}</div>@endif
                    </div>
                    <div class="col-md-5 text-center">
                        <div class="trw-qr" id="trw_qr" data-qr="{{ $b['id'] }}"></div>
                        <div class="font-weight-bold mt-2" style="letter-spacing:2px;font-size:18px" id="trw_code">{{ $b['id'] }}</div>
                        <div class="small text-muted">{{ trans('lang.trw_show_code') }}</div>
                    </div>
                </div>
                @if ($missed)<div class="alert alert-warning small mt-3 mb-0">{{ trans('lang.trw_missed_help') }}</div>@endif
                @if ($state === 'open')<div class="alert alert-warning small mt-3 mb-0">{{ trans('lang.trw_open_help') }}</div>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap mt-3 no-print" style="gap:8px" id="trw_actions">
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="fa fa-print mr-1"></i> {{ trans('lang.trw_print') }}</button>
            @if ($canMove)<a href="{{ route('trw.move', $b['id']) }}" class="btn btn-primary">{{ $state === 'open' || $missed ? trans('lang.trw_rebook') : trans('lang.trw_reschedule') }}</a>@endif
            @if ($state === 'booked' && !$missed)
                <form method="POST" action="{{ route('trw.cancel', $b['id']) }}" onsubmit="return confirm({{ json_encode(trans('lang.trw_cancel_confirm')) }})">@csrf
                    <button type="submit" class="btn btn-outline-danger">{{ trans('lang.trw_cancel') }}</button></form>
            @endif
        </div>
        @if (!empty($b['history']))
            <h6 class="font-weight-bold mt-4">{{ trans('lang.trw_changes') }}</h6>
            <ul class="list-unstyled small" id="trw_history">
                @foreach ((array)$b['history'] as $h)
                    <li class="mb-1">{{ Shop::display($h['at'] ?? null, 'd M Y, H:i') }} · {{ trans('lang.trw_move_' . (in_array($h['kind'] ?? '', ['cancel', 'rebook', 'reschedule'], true) ? $h['kind'] : 'reschedule')) }}{{ !empty($h['toLabel']) ? ' → ' . $h['toLabel'] : '' }}@if ((float)($h['fee'] ?? 0) + (float)($h['diff'] ?? 0) > 0) · {{ $money((float)($h['fee'] ?? 0) + (float)($h['diff'] ?? 0)) }}@endif</li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    $(function () {
        if (typeof QRCode === 'undefined') { return; }
        $('#trw_qr').each(function () { new QRCode(this, { text: String($(this).data('qr')), width: 170, height: 170, correctLevel: QRCode.CorrectLevel.M }); });
    });
</script>
