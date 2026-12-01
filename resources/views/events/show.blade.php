@include('layouts.app')
@include('layouts.header')
@include('events._styles')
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
    $canBuy = $onSale && Auth::check() && $methods;
    $endText = '';
    if (($e['endAt'] ?? null) instanceof DateTimeInterface && ($e['startAt'] ?? null) instanceof DateTimeInterface) {
        $endText = $e['endAt']->getTimestamp() - $e['startAt']->getTimestamp() < 86400 ? EventShop::localDate($e['endAt'], $tz, 'H:i') : EventShop::localDate($e['endAt'], $tz, 'D d M Y, H:i');
    }
    $lat = is_numeric($e['latitude'] ?? null) ? (float)$e['latitude'] : null;
    $lng = is_numeric($e['longitude'] ?? null) ? (float)$e['longitude'] : null;
    $mapQ = ($lat !== null && $lng !== null && !($lat == 0 && $lng == 0)) ? $lat . ',' . $lng : trim(($e['venueName'] ?? '') . ' ' . ($e['venueAddress'] ?? ''));
@endphp
<div class="product-detail-page pt-5 mb-5 event-detail-page" style="background:#f8f9fb">
    <div class="container position-relative pb-4">
        @if ($error)
            <div class="alert alert-danger" id="event_error">{{ $error }}</div>
        @endif

        {{-- the top: picture and the essentials --}}
        <div class="row mb-4">
            <div class="col-lg-7 mb-4 mb-lg-0 spd-ev-hero">
                <img src="{{ $e['image'] ?? '' }}" alt="" onerror="this.onerror=null;this.src='{{ asset('img/event_placeholder.png') }}'">
            </div>
            <div class="col-lg-5">
                <div class="spd-ev-panel h-100 d-flex flex-column">
                    <div class="mb-2">@include('events._pill', ['state' => $state])
                        @if (!empty($e['categoryName']))<span class="spd-ev-cat ml-1 mb-0">{{ $e['categoryName'] }}</span>@endif</div>
                    <h2 class="font-weight-bold mb-3" id="event_title" style="font-size:28px">{{ $e['title'] ?? '' }}</h2>
                    @if (in_array($state, ['postponed', 'canceled'], true) && !empty($e['statusNote']))
                        <p class="small text-muted mb-3">{{ $e['statusNote'] }}</p>
                    @endif
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-calendar"></i></span>
                        <span><span class="lb">{{ trans('lang.event_when') }}</span><span class="vl">{{ EventShop::localDate($e['startAt'] ?? null, $tz) }}@if ($endText !== '') – {{ $endText }}@endif</span></span></div>
                    <div class="spd-ev-row"><span class="ic"><i class="fa fa-map-marker"></i></span>
                        <span><span class="lb">{{ trans('lang.event_where') }}</span><span class="vl">{{ $e['venueName'] ?? '' }}</span>
                            @if (!empty($e['venueAddress']) && $e['venueAddress'] !== ($e['venueName'] ?? ''))<span class="small text-muted d-block">{{ $e['venueAddress'] }}</span>@endif</span></div>
                    @if ($organizer)
                        <div class="spd-ev-row"><span class="ic"><i class="fa fa-user"></i></span>
                            <span><span class="lb">{{ trans('lang.event_organizer') }}</span><span class="vl">{{ $organizer['name'] ?? '' }}</span></span></div>
                    @endif
                    <div class="mt-auto">
                        @if (isset($e['fromPrice']) && $e['fromPrice'] !== null)
                            <div class="spd-ev-from" id="event_from"><small>{{ trans('lang.event_tickets_from') }}</small><strong>{{ $money($e['fromPrice']) }}</strong></div>
                        @endif
                        @if ($onSale)
                            <a href="#buy" class="spd-ev-buy">{{ trans('lang.event_buy') }}</a>
                        @else
                            <div class="alert alert-secondary mb-0 text-center">{{ trans('lang.event_not_on_sale') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                {{-- the tickets and the purchase --}}
                <div class="spd-ev-panel mb-4" id="buy">
                    <h4 class="spd-ev-h"><i class="fa fa-ticket"></i>{{ trans('lang.event_ticket_types') }}</h4>
                    <form method="POST" action="{{ route('events.buy', $e['id']) }}" id="eventBuyForm" novalidate>
                        @csrf
                        <div id="eventTypes">
                            @foreach ($types as $t)
                                @if (!$t['isActive']) @continue @endif
                                <div class="spd-ev-type {{ $t['onSale'] ? '' : 'off' }}">
                                    <div class="flex-grow-1">
                                        <div class="nm">{{ $t['name'] }}</div>
                                        <div class="left">@if ($t['onSale']){{ trans('lang.event_left_n', ['n' => $t['left']]) }}@else<span class="badge badge-danger">{{ trans('lang.event_state_sold_out') }}</span>@endif</div>
                                    </div>
                                    <div class="pr">{{ $money($t['price']) }}</div>
                                    @if ($canBuy)
                                        @if ($t['onSale'])
                                            <div class="spd-ev-qty" data-name="{{ $t['name'] }}">
                                                <button type="button" class="qty-minus" aria-label="-">&minus;</button>
                                                <input type="number" name="qty[{{ $t['id'] }}]" class="event-qty" min="0" max="{{ min($t['left'], $max) }}" step="1" inputmode="numeric"
                                                       value="{{ (int)($old[$t['id']] ?? 0) }}" data-price="{{ $t['price'] }}" data-left="{{ $t['left'] }}">
                                                <button type="button" class="qty-plus" aria-label="+">+</button>
                                            </div>
                                        @else
                                            <div style="width:126px"></div>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if (!$onSale)
                            <p class="text-muted mb-0">{{ trans('lang.event_not_on_sale') }}</p>
                        @elseif (!Auth::check())
                            <a href="{{ route('login') }}" class="spd-ev-buy mt-2">{{ trans('lang.event_sign_in_to_buy') }}</a>
                        @elseif (!$methods)
                            <p class="text-muted mb-0">{{ trans('lang.event_method_unavailable') }}</p>
                        @else
                            <p class="small text-muted mb-1">{{ trans('lang.event_max_per_purchase', ['max' => $max]) }}</p>
                            <div class="text-danger small mb-2" id="event_qty_error" style="display:none"></div>
                            <h6 class="font-weight-bold mt-3 mb-2">{{ trans('lang.event_pay_with') }}</h6>
                            @foreach ($methods as $key => $label)
                                <label class="spd-ev-method" for="pay_{{ $key }}">
                                    <input type="radio" id="pay_{{ $key }}" name="method" value="{{ $key }}" {{ old('method', array_key_first($methods)) === $key ? 'checked' : '' }}>
                                    <span class="font-weight-bold">{{ $label }}</span>
                                    @if ($key === 'wallet')<small class="text-muted ml-auto">{{ trans('lang.event_balance', ['amount' => $money($balance)]) }}</small>@endif
                                </label>
                            @endforeach
                            <div class="spd-ev-total">
                                <span><span class="d-block text-muted small" id="event_count">0 {{ trans('lang.event_tickets_word') }}</span><span class="font-weight-bold">{{ trans('lang.event_total') }}</span></span>
                                <strong id="event_total" data-symbol="{{ $currencyData['symbol'] ?? $cur }}" data-right="{{ !empty($currencyData['symbolAtRight']) ? 1 : 0 }}" data-decimals="{{ EventShop::decimals($cur) }}">{{ $money(0) }}</strong>
                            </div>
                            <button type="submit" class="spd-ev-buy mt-3" id="eventPayBtn" disabled>{{ trans('lang.event_pay_now') }}</button>
                            <p class="text-muted small mt-2 mb-0">{{ trans('lang.event_buy_note') }}</p>
                        @endif
                    </form>
                </div>

                @foreach (['description' => ['event_description', 'fa-info-circle'], 'program' => ['event_program', 'fa-list-ul'], 'practicalInfo' => ['event_practical', 'fa-lightbulb-o'], 'conditions' => ['event_conditions', 'fa-file-text-o']] as $k => [$label, $icon])
                    @if (trim((string)($e[$k] ?? '')) !== '')
                        <div class="spd-ev-panel mb-4 event-part" id="event_{{ $k }}">
                            <h4 class="spd-ev-h"><i class="fa {{ $icon }}"></i>{{ trans('lang.' . $label) }}</h4>
                            <div class="spd-ev-text">{{ $e[$k] }}</div>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="col-lg-4">
                <div class="spd-ev-panel mb-4" id="event_accessInfo">
                    <h4 class="spd-ev-h"><i class="fa fa-map-marker"></i>{{ trans('lang.event_access') }}</h4>
                    @if ($mapQ !== '')
                        <div class="spd-ev-map mb-3"><iframe loading="lazy" src="https://maps.google.com/maps?hl=en&amp;q={{ urlencode($mapQ) }}&amp;z=15&amp;output=embed"></iframe></div>
                    @endif
                    <div class="font-weight-bold">{{ $e['venueName'] ?? '' }}</div>
                    @if (!empty($e['venueAddress']))<div class="small text-muted mb-2">{{ $e['venueAddress'] }}</div>@endif
                    @if (trim((string)($e['accessInfo'] ?? '')) !== '')<div class="spd-ev-text small">{{ $e['accessInfo'] }}</div>@endif
                    @if ($lat !== null && $lng !== null)
                        <a class="d-inline-block mt-2" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps?q={{ $lat }},{{ $lng }}"><i class="fa fa-external-link mr-1"></i>{{ trans('lang.event_open_map') }}</a>
                    @endif
                </div>
                @if ($organizer)
                    <div class="spd-ev-panel mb-4" id="event_organizer">
                        <h4 class="spd-ev-h"><i class="fa fa-user"></i>{{ trans('lang.event_organizer') }}</h4>
                        <div class="d-flex align-items-center mb-2">
                            @if (!empty($organizer['logo']))<img src="{{ $organizer['logo'] }}" alt="" style="width:56px;height:56px;object-fit:cover;border-radius:50%" class="mr-3">@endif
                            <div><div class="font-weight-bold">{{ $organizer['name'] ?? '' }}</div>
                                @if (!empty($organizer['website']))<a href="{{ $organizer['website'] }}" target="_blank" rel="noopener noreferrer" class="small">{{ $organizer['website'] }}</a>@endif</div>
                        </div>
                        @if (!empty($organizer['description']))<p class="text-muted small mb-0 spd-ev-text">{{ $organizer['description'] }}</p>@endif
                    </div>
                @endif
                @if (!empty($e['documents']))
                    <div class="spd-ev-panel mb-4" id="event_documents">
                        <h4 class="spd-ev-h"><i class="fa fa-file-pdf-o"></i>{{ trans('lang.event_documents') }}</h4>
                        @foreach ($e['documents'] as $doc)
                            @if (preg_match('#^https://#i', (string)($doc['url'] ?? '')))
                                <a href="{{ $doc['url'] }}" target="_blank" rel="noopener noreferrer" class="spd-ev-doc"><i class="fa fa-file-pdf-o"></i><span class="flex-grow-1">{{ $doc['name'] ?? '' }}</span><i class="fa fa-download" style="color:#9ca3af;font-size:16px"></i></a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if ($similar)
            <section class="most-popular-store-section mt-2">
                <div class="title d-flex align-items-center"><h5>{{ trans('lang.event_similar') }}</h5></div>
                <div class="row spd-ev-grid">@foreach ($similar as $s)@include('events._card', ['e' => $s])@endforeach</div>
            </section>
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(function () {
        var max = {{ $max }};
        var $total = $('#event_total');
        var texts = { tooMany: {!! json_encode(trans('lang.event_too_many', ['max' => $max])) !!}, left: {!! json_encode(trans('lang.event_not_enough_left', ['name' => ':name', 'left' => ':left'])) !!}, whole: {!! json_encode(trans('lang.event_bad_quantity')) !!}, word: {!! json_encode(trans('lang.event_tickets_word')) !!}, one: {!! json_encode(trans('lang.event_ticket_word')) !!} };
        function money(v) {
            var d = parseInt($total.data('decimals'), 10) || 0, s = String($total.data('symbol') || '');
            var t = Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
            return $total.data('right') == 1 ? t + ' ' + s : s + t;
        }
        /* each quantity: a whole number between 0 and the tickets left of its type; all together at most the
           event's limit per purchase. The server checks the same again. */
        function update() {
            var sum = 0, count = 0, error = '';
            $('.event-qty').each(function () {
                var $i = $(this), left = parseInt($i.data('left'), 10) || 0, raw = String($i.val()).trim(), n = parseInt(raw, 10);
                var notWhole = raw !== '' && !/^\d+$/.test(raw), bad = notWhole || (raw !== '' && n > left);
                $i.closest('.spd-ev-qty').toggleClass('err', bad);
                if (bad && !error) { error = notWhole ? texts.whole : texts.left.replace(':name', $i.closest('.spd-ev-qty').data('name')).replace(':left', left); }
                n = isNaN(n) || notWhole ? 0 : n;
                count += n;
                sum += n * parseFloat($i.data('price'));
            });
            if (!error && count > max) { error = texts.tooMany; $('.spd-ev-qty').addClass('err'); }
            else if (!error) { $('.spd-ev-qty').removeClass('err'); }
            $('#event_qty_error').text(error).toggle(error !== '');
            $total.text(money(sum));
            $('#event_count').text(count + ' ' + (count === 1 ? texts.one : texts.word));
            $('#eventPayBtn').prop('disabled', count === 0 || error !== '');
        }
        $(document).on('input change', '.event-qty', update);
        $(document).on('click', '.qty-plus, .qty-minus', function () {
            var $i = $(this).siblings('input'), n = parseInt($i.val(), 10) || 0, left = parseInt($i.data('left'), 10) || 0;
            n = $(this).hasClass('qty-plus') ? Math.min(n + 1, left) : Math.max(n - 1, 0);
            $i.val(n);
            update();
        });
        update();
        $('#eventBuyForm').on('submit', function (ev) {
            update();
            if ($('#eventPayBtn').prop('disabled')) { ev.preventDefault(); return; }
            $('#eventPayBtn').prop('disabled', true);
        });
    });
</script>
