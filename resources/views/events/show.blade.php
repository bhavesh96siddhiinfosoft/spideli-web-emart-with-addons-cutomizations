@include('layouts.app')
@include('layouts.header')
{{-- F5: the event page (the client's list: image, name, date, venue, "from" price, status, Buy, ticket types,
     description and program, venue and access, practical information and conditions, organizer, similar events, PDFs). --}}
@php
    use App\Services\EventShop;
    $e = $event;
    $cur = $currency;
    $money = function ($v) use ($currencyData, $cur) { return $currencyData && !empty($currencyData['symbol']) ? formatCurrency($v, $currencyData) : number_format((float)$v, EventShop::decimals($cur)) . ' ' . $cur; };
    $tz = $e['timezone'] ?? null;
    $onSale = in_array($state, ['available', 'almost_sold_out'], true);
    $max = max(1, (int)($e['maxPerOrder'] ?? 10));
    $old = (array)old('qty', []);
@endphp
<div class="rentalcar-detail-page pt-5 product-detail-page mb-4 event-detail-page">
    <div class="container position-relative">
        @if ($error)
            <div class="alert alert-danger" id="event_error">{{ $error }}</div>
        @endif
        <div class="row">
            <div class="col-md-7 mb-4">
                <img src="{{ $e['image'] ?? '' }}" alt="" class="img-fluid rounded w-100" style="max-height:420px;object-fit:cover" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'">
            </div>
            <div class="col-md-5 mb-4">
                <div class="card p-4 h-100">
                    <div class="mb-2">@include('events._pill', ['state' => $state])
                        @if (!empty($e['categoryName']))<span class="badge badge-light ml-1">{{ $e['categoryName'] }}</span>@endif</div>
                    <h2 class="font-weight-bold mb-3" id="event_title">{{ $e['title'] ?? '' }}</h2>
                    <p class="mb-2"><i class="fa fa-calendar mr-2"></i>{{ EventShop::localDate($e['startAt'] ?? null, $tz) }}@if (!empty($e['endAt'])) – {{ EventShop::localDate($e['endAt'], $tz, 'H:i') }}@endif</p>
                    <p class="mb-2"><i class="fa fa-map-marker mr-2"></i>{{ $e['venueName'] ?? '' }}@if (!empty($e['venueAddress'])), {{ $e['venueAddress'] }}@endif</p>
                    @if (isset($e['fromPrice']) && $e['fromPrice'] !== null)
                        <p class="h4 font-weight-bold mb-2" id="event_from">{{ trans('lang.event_from') }} {{ $money($e['fromPrice']) }}</p>
                    @endif
                    @if (!empty($e['statusNote']))<div class="alert alert-info py-2 mb-2">{{ $e['statusNote'] }}</div>@endif
                    @if ($onSale)
                        <a href="#buy" class="btn btn-primary btn-lg btn-block mt-auto">{{ trans('lang.event_buy') }}</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-8">
                {{-- ticket types and the purchase --}}
                <div class="card p-4 mb-4" id="buy">
                    <h4 class="font-weight-bold mb-3">{{ trans('lang.event_ticket_types') }}</h4>
                    <form method="POST" action="{{ route('events.buy', $e['id']) }}" id="eventBuyForm">
                        @csrf
                        <div class="table-responsive">
                            <table class="table mb-3" id="eventTypes">
                                <thead><tr><th>{{ trans('lang.event_ticket_type') }}</th><th>{{ trans('lang.event_price') }}</th><th>{{ trans('lang.event_left') }}</th>@if ($onSale && $methods)<th>{{ trans('lang.event_quantity') }}</th>@endif</tr></thead>
                                <tbody>
                                @foreach ($types as $t)
                                    @if (!$t['isActive']) @continue @endif
                                    <tr>
                                        <td class="font-weight-bold">{{ $t['name'] }}</td>
                                        <td>{{ $money($t['price']) }}</td>
                                        <td>@if ($t['onSale']){{ $t['left'] }}@else<span class="badge badge-danger">{{ trans('lang.event_state_sold_out') }}</span>@endif</td>
                                        @if ($onSale && $methods)
                                            <td style="width:120px">
                                                @if ($t['onSale'])
                                                    <select name="qty[{{ $t['id'] }}]" class="form-control event-qty" data-price="{{ $t['price'] }}">
                                                        @for ($i = 0; $i <= min($t['left'], $max); $i++)<option value="{{ $i }}" {{ (int)($old[$t['id']] ?? 0) === $i ? 'selected' : '' }}>{{ $i }}</option>@endfor
                                                    </select>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (!$onSale)
                            <p class="text-muted mb-0">{{ trans('lang.event_not_on_sale') }}</p>
                        @elseif (!Auth::check())
                            <a href="{{ route('login') }}" class="btn btn-primary btn-block">{{ trans('lang.event_sign_in_to_buy') }}</a>
                        @elseif (!$methods)
                            <p class="text-muted mb-0">{{ trans('lang.event_method_unavailable') }}</p>
                        @else
                            <p class="text-muted small">{{ trans('lang.event_max_per_purchase', ['max' => $max]) }}</p>
                            <h6 class="font-weight-bold">{{ trans('lang.event_pay_with') }}</h6>
                            @foreach ($methods as $key => $label)
                                <div class="custom-control custom-radio mb-2">
                                    <input type="radio" class="custom-control-input" id="pay_{{ $key }}" name="method" value="{{ $key }}" {{ old('method', array_key_first($methods)) === $key ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="pay_{{ $key }}">{{ $label }}@if ($key === 'wallet') <small class="text-muted">({{ trans('lang.event_balance', ['amount' => $money($balance)]) }})</small>@endif</label>
                                </div>
                            @endforeach
                            <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                                <span class="h5 mb-0">{{ trans('lang.event_total') }}</span>
                                <span class="h4 font-weight-bold mb-0" id="event_total" data-symbol="{{ $currencyData['symbol'] ?? $cur }}" data-right="{{ !empty($currencyData['symbolAtRight']) ? 1 : 0 }}" data-decimals="{{ EventShop::decimals($cur) }}">{{ $money(0) }}</span>
                            </div>
                            <button type="submit" class="btn btn-primary btn-lg btn-block" id="eventPayBtn" disabled>{{ trans('lang.event_pay_now') }}</button>
                            <p class="text-muted small mt-2 mb-0">{{ trans('lang.event_buy_note') }}</p>
                        @endif
                    </form>
                </div>

                @foreach (['description' => 'event_description', 'program' => 'event_program', 'accessInfo' => 'event_access', 'practicalInfo' => 'event_practical', 'conditions' => 'event_conditions'] as $k => $label)
                    @if (trim((string)($e[$k] ?? '')) !== '')
                        <div class="card p-4 mb-4 event-part" id="event_{{ $k }}">
                            <h5 class="font-weight-bold mb-2">{{ trans('lang.' . $label) }}</h5>
                            <div style="white-space:pre-line">{{ $e[$k] }}</div>
                            @if ($k === 'accessInfo' && is_numeric($e['latitude'] ?? null) && is_numeric($e['longitude'] ?? null))
                                <a class="d-inline-block mt-2" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q={{ (float)$e['latitude'] }},{{ (float)$e['longitude'] }}"><i class="fa fa-map mr-1"></i>{{ trans('lang.event_open_map') }}</a>
                            @endif
                        </div>
                    @endif
                @endforeach
                @if (empty(trim((string)($e['accessInfo'] ?? ''))) && is_numeric($e['latitude'] ?? null) && is_numeric($e['longitude'] ?? null))
                    <div class="card p-4 mb-4"><a target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q={{ (float)$e['latitude'] }},{{ (float)$e['longitude'] }}"><i class="fa fa-map mr-1"></i>{{ trans('lang.event_open_map') }}</a></div>
                @endif
            </div>

            <div class="col-md-4">
                @if ($organizer)
                    <div class="card p-4 mb-4" id="event_organizer">
                        <h5 class="font-weight-bold mb-3">{{ trans('lang.event_organizer') }}</h5>
                        <div class="d-flex align-items-center mb-2">
                            @if (!empty($organizer['logo']))<img src="{{ $organizer['logo'] }}" alt="" style="width:56px;height:56px;object-fit:cover;border-radius:50%" class="mr-3">@endif
                            <div><div class="font-weight-bold">{{ $organizer['name'] ?? '' }}</div>
                                @if (!empty($organizer['website']))<a href="{{ $organizer['website'] }}" target="_blank" rel="noopener noreferrer" class="small">{{ $organizer['website'] }}</a>@endif</div>
                        </div>
                        @if (!empty($organizer['description']))<p class="text-muted mb-0" style="white-space:pre-line">{{ $organizer['description'] }}</p>@endif
                    </div>
                @endif
                @if (!empty($e['documents']))
                    <div class="card p-4 mb-4" id="event_documents">
                        <h5 class="font-weight-bold mb-3">{{ trans('lang.event_documents') }}</h5>
                        @foreach ($e['documents'] as $doc)
                            @if (preg_match('#^https://#i', (string)($doc['url'] ?? '')))
                                <a href="{{ $doc['url'] }}" target="_blank" rel="noopener noreferrer" class="d-block mb-2"><i class="fa fa-file-pdf-o mr-2"></i>{{ $doc['name'] ?? '' }}</a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if ($similar)
            <section class="popular-services mt-2">
                <div class="title d-flex align-items-center"><h5>{{ trans('lang.event_similar') }}</h5></div>
                <div class="row">@foreach ($similar as $s)@include('events._card', ['e' => $s])@endforeach</div>
            </section>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(function () {
        var $total = $('#event_total');
        function money(v) {
            var d = parseInt($total.data('decimals'), 10) || 0, s = String($total.data('symbol') || '');
            var t = Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
            return $total.data('right') == 1 ? t + ' ' + s : s + t;
        }
        function update() {
            var sum = 0, count = 0;
            $('.event-qty').each(function () { var n = parseInt($(this).val(), 10) || 0; count += n; sum += n * parseFloat($(this).data('price')); });
            $total.text(money(sum));
            $('#eventPayBtn').prop('disabled', count === 0 || count > {{ $max }});
        }
        $(document).on('change', '.event-qty', update);
        update();
        $('#eventBuyForm').on('submit', function () { $('#eventPayBtn').prop('disabled', true); });
    });
</script>
