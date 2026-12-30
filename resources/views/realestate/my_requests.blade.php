@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate: the customer's requests (visit, rent, buy, and the paid estimate), with the answer of the owner or the
     agency; Cancel while a request is still new (not a paid estimate: the agency answers it, or the client is refunded). --}}
@php
    use App\Services\RealEstateShop;
    $badge = ['new' => 'warning', 'in_progress' => 'info', 'visit_planned' => 'primary', 'done' => 'success', 'refused' => 'danger', 'cancelled' => 'secondary', 'expired' => 'dark'];
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-4">{{ trans('lang.re_my_requests') }}</h3>
        @if ($ok)<div class="alert alert-success" id="re_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="re_error">{{ $error }}</div>@endif
        @forelse ($rows as $id => $r)
            @php
                $st = array_key_exists($r['status'] ?? '', $badge) ? $r['status'] : 'new';
                $kind = in_array($r['kind'] ?? '', array_merge(RealEstateShop::KINDS, ['estimate']), true) ? $r['kind'] : 'visit';
                $isEstimate = $kind === 'estimate';
                $pay = in_array($r['paymentStatus'] ?? '', ['paid', 'refunded', 'settled'], true) ? $r['paymentStatus'] : '';
                $cur = strtoupper((string)($r['currency'] ?? ''));
                $ans = is_array($r['answer'] ?? null) ? $r['answer'] : [];
                $prop = $r['property'] ?? [];
            @endphp
            <div class="spd-ev-panel mb-3 re-request" id="req_{{ $id }}">
                <div class="d-flex flex-wrap align-items-start">
                    @if (!empty($prop['photo']))<img src="{{ $prop['photo'] }}" alt="" style="width:90px;height:70px;object-fit:cover;border-radius:10px" class="mr-3 mb-2" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'">@endif
                    <div class="flex-grow-1">
                        <div class="mb-1"><span class="badge badge-{{ $badge[$st] }}">{{ trans('lang.re_req_' . $st) }}</span> <span class="spd-ev-cat mb-0">{{ trans('lang.re_kind_' . $kind) }}</span></div>
                        <h6 class="font-weight-bold mb-1">
                            @if ($isEstimate){{ trans('lang.re_est_with', ['agency' => $r['agencyName'] ?? '']) }}
                            @elseif (!empty($prop['published']))<a href="{{ route('re.property', $r['propertyId']) }}">{{ $prop['title'] ?? '' }}</a>@else{{ $prop['title'] ?? '' }}@endif
                        </h6>
                        <div class="small text-muted">{{ $prop['city'] ?? '' }} · {{ trans('lang.re_sent_on') }} {{ ($r['createdAt'] ?? null) instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($r['createdAt'])->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') : '' }}</div>
                        @if (!empty($r['preferredSlots']) && is_array($r['preferredSlots']))
                            <div class="small mt-1">{{ trans('lang.re_preferred_slots') }}: {{ implode(' / ', array_map(function ($s) { return is_array($s) ? trim(($s['date'] ?? '') . ' ' . ($s['time'] ?? '')) : ''; }, $r['preferredSlots'])) }}</div>
                        @endif
                        @if (isset($r['offeredPrice']) && is_numeric($r['offeredPrice']))
                            <div class="small mt-1">{{ trans('lang.re_offered_price') }}: {{ RealEstateShop::price($r['offeredPrice'], $currencies[$cur] ?? [], $cur) }}</div>
                        @endif
                        @if ($isEstimate)
                            @php $of = is_array($r['estimateOf'] ?? null) ? $r['estimateOf'] : []; @endphp
                            <div class="small mt-1 re-est-info">{{ trim(($of['address'] ?? '') . (!empty($of['address']) && !empty($of['city']) ? ', ' : '') . ($of['city'] ?? '')) }}</div>
                            @php $ofPhotos = array_values(array_filter((array)($of['photos'] ?? []), function ($u) { return is_string($u) && preg_match(\App\Services\RealEstateEstimate::PHOTO, $u); })); @endphp
                            @if ($ofPhotos)<div class="d-flex flex-wrap mt-1 re-est-photos" style="gap:6px">@foreach ($ofPhotos as $u)<a href="{{ $u }}" target="_blank" rel="noopener"><img src="{{ $u }}" alt="" style="width:56px;height:42px;object-fit:cover;border-radius:6px"></a>@endforeach</div>@endif
                            <div class="small mt-1">{{ trans('lang.re_est_paid_amount') }}: {{ RealEstateShop::price($r['price'] ?? null, $currencies[$cur] ?? [], $cur) }}
                                @if ($pay !== '')<span class="badge badge-{{ ['paid' => 'info', 'refunded' => 'secondary', 'settled' => 'success'][$pay] }} ml-1 re-est-pay">{{ trans('lang.re_est_pay_' . $pay) }}</span>@endif</div>
                            @if ($pay === 'paid' && ($r['answerBy'] ?? null) instanceof DateTimeInterface)<div class="small text-muted">{{ trans('lang.re_est_answer_by', ['date' => DateTimeImmutable::createFromInterface($r['answerBy'])->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y')]) }}</div>@endif
                        @endif
                        @if (!empty($r['message']) && is_string($r['message']))<div class="small text-muted mt-1" style="white-space:pre-line">{{ $r['message'] }}</div>@endif
                        @if ($ans)
                            <div class="mt-2 p-2" style="background:var(--ev-accent-soft);border-radius:10px">
                                <strong class="small d-block">{{ trans('lang.re_answer') }}</strong>
                                @if (!empty($ans['text']) && is_string($ans['text']))<div class="small" style="white-space:pre-line">{{ $ans['text'] }}</div>@endif
                                @if (isset($ans['estimateMin'], $ans['estimateMax']) && is_numeric($ans['estimateMin']) && is_numeric($ans['estimateMax']))<div class="small re-est-range">{{ trans('lang.re_est_range') }}: {{ RealEstateShop::price($ans['estimateMin'], $currencies[$cur] ?? [], $cur) }} – {{ RealEstateShop::price($ans['estimateMax'], $currencies[$cur] ?? [], $cur) }}</div>@endif
                                @if (($ans['visitAt'] ?? null) instanceof DateTimeInterface)<div class="small">{{ trans('lang.re_visit_at') }}: {{ $ans['visitAt']->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') }}</div>@endif
                            </div>
                        @endif
                    </div>
                    @if ($st === 'new' && !$isEstimate)
                        <form method="POST" action="{{ route('re.cancel', $id) }}" class="ml-auto re-cancel-form" onsubmit="return confirm({{ json_encode(trans('lang.re_cancel_confirm')) }})">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.re_cancel') }}</button>
                        </form>
                    @endif
                </div>
                @php
                    $vfee = \App\Services\RealEstateVisitShop::hasFee($r + ['kind' => $kind]);
                    $vps = \App\Services\RealEstateVisitShop::payStatus($r);
                    $vterms = \App\Services\RealEstateVisitShop::cancelTerms($r + ['kind' => $kind]);
                    $vcur = strtoupper((string)($r['visitFee']['currency'] ?? $cur));
                    $vby = \App\Services\RealEstateVisitShop::payBy($r);
                    $vrep = is_array($r['visitReport'] ?? null) ? $r['visitReport'] : null;
                @endphp
                @if ($kind === 'visit' && ($vfee || $vterms))
                    {{-- F100: the visit fee: pay to confirm, or a proof; cancel (24 h rule); report a no-show (72 h) --}}
                    <div class="mt-3 pt-2 border-top re-visit-fee-box" id="visit_{{ $id }}">
                        @if ($vfee)
                            <div class="d-flex flex-wrap align-items-center" style="gap:8px">
                                <span class="small">{{ trans('lang.re_visit_fee') }}: <strong>{{ RealEstateShop::price($r['visitFee']['amount'], $currencies[$vcur] ?? [], $vcur) }}</strong></span>
                                <span class="badge badge-{{ ['paid' => 'success', 'paid_outside' => 'success', 'proof_sent' => 'info', 'refunded' => 'secondary'][$vps] ?? 'warning' }} re-visit-pay">{{ trans('lang.re_visit_pay_' . $vps) }}</span>
                                @if (\App\Services\RealEstateVisitShop::canPay($r + ['kind' => $kind]))
                                    <span class="small text-danger">{{ trans('lang.re_visit_pay_before', ['date' => $vby ? $vby->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') : '']) }}</span>
                                    <a href="{{ route('re.visit', $id) }}" class="btn btn-sm btn-primary ml-auto re-visit-pay-btn">{{ trans('lang.re_visit_pay_to_confirm') }}</a>
                                @elseif ($vps === 'proof_sent')<span class="small text-muted">{{ trans('lang.re_visit_proof_waiting') }}</span>
                                @elseif (in_array($vps, ['paid', 'paid_outside'], true) && $st === 'visit_planned')<span class="small text-success">{{ trans('lang.re_visit_confirmed') }}</span>@endif
                            </div>
                        @endif
                        @if ($vterms)
                            <form method="POST" action="{{ route('re.visit.cancel', $id) }}" class="mt-2 re-visit-cancel-form" onsubmit="return confirm({{ json_encode(trans('lang.re_visit_cancel_confirm_' . $vterms)) }})">@csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.re_visit_cancel') }}</button>
                                <span class="small text-muted ml-2">{{ trans('lang.re_visit_cancel_terms_' . $vterms) }}</span>
                            </form>
                        @endif
                        @if (\App\Services\RealEstateVisitShop::canReport($r + ['kind' => $kind]))
                            <form method="POST" action="{{ route('re.visit.report', $id) }}" class="mt-2 re-visit-report-form">@csrf
                                <label class="small mb-1">{{ trans('lang.re_visit_report_title') }}</label>
                                <div class="d-flex" style="gap:8px"><input type="text" name="reason" class="form-control form-control-sm" maxlength="1000" required placeholder="{{ trans('lang.re_visit_report_ph') }}">
                                    <button type="submit" class="btn btn-sm btn-outline-warning">{{ trans('lang.re_visit_report_send') }}</button></div>
                            </form>
                        @endif
                        @if ($vrep)
                            <div class="small mt-2 re-visit-report-state">{{ trans('lang.re_visit_report_state_' . (in_array($vrep['decision'] ?? '', ['refunded', 'closed'], true) ? $vrep['decision'] : 'open')) }}@if (!empty($vrep['note'])) · {{ $vrep['note'] }}@endif</div>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            @if (!$reservations)
            <div class="text-center py-5" id="re_no_requests">
                <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                <p class="text-muted mt-3">{{ trans('lang.re_no_requests') }}</p>
                <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.re_browse') }}</a>
            </div>
            @endif
        @endforelse
        {{-- RE6 (client, 10 Dec): the customer's pre-sale reservations; the agency (or the owner) confirms with the deposit paid to it outside Spideli --}}
        @if ($reservations)
            @php $rb = ['requested' => 'warning', 'confirmed' => 'success', 'refused' => 'danger', 'cancelled' => 'secondary']; @endphp
            <h5 class="font-weight-bold mt-4 mb-3" id="my_reservations">{{ trans('lang.rps_my_reservations') }}</h5>
            @foreach ($reservations as $rid => $r)
                @php
                    $rs = array_key_exists($r['status'] ?? '', $rb) ? $r['status'] : 'requested';
                    $rcur = strtoupper((string)($r['currency'] ?? ''));
                    $dep = is_array($r['deposit'] ?? null) ? $r['deposit'] : [];
                @endphp
                <div class="spd-ev-panel mb-3 re-reservation" id="rsv_{{ $rid }}">
                    <div class="d-flex flex-wrap align-items-start">
                        @if ($r['project']['photo'] !== '')<img src="{{ $r['project']['photo'] }}" alt="" style="width:90px;height:70px;object-fit:cover;border-radius:10px" class="mr-3 mb-2" onerror="this.onerror=null;this.src='{{ asset('img/realestate_placeholder.png') }}'">@endif
                        <div class="flex-grow-1">
                            <div class="mb-1"><span class="badge badge-{{ $rb[$rs] }}">{{ trans('lang.rps_res_' . $rs) }}</span> <span class="spd-ev-cat mb-0">{{ trans('lang.rps_kind') }}</span></div>
                            <h6 class="font-weight-bold mb-1">{{ $r['unit']['title'] }} ·
                                @if ($r['project']['public'])<a href="{{ route('re.project', $r['projectId']) }}">{{ $r['project']['title'] }}</a>@else{{ $r['project']['title'] }}@endif</h6>
                            <div class="small text-muted">{{ $r['project']['city'] }} · {{ trans('lang.re_sent_on') }} {{ ($r['createdAt'] ?? null) instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($r['createdAt'])->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') : '' }}</div>
                            @if (is_numeric($r['unit']['price']))<div class="small mt-1">{{ trans('lang.re_sale_price') }}: {{ RealEstateShop::price($r['unit']['price'], $currencies[$rcur] ?? [], $rcur) }}</div>@endif
                            @if (!empty($r['message']) && is_string($r['message']))<div class="small text-muted mt-1" style="white-space:pre-line">{{ $r['message'] }}</div>@endif
                            @if ($rs === 'requested')<div class="small mt-1">{{ trans('lang.rps_waiting') }}</div>@endif
                            @if ($rs === 'confirmed')
                                <div class="mt-2 p-2 small" style="background:var(--ev-accent-soft);border-radius:10px">{{ trans('lang.rps_confirmed_help') }}
                                    @if (is_numeric($dep['amount'] ?? null) && $dep['amount'] > 0)<div class="rps-deposit">{{ trans('lang.rps_deposit_line', ['amount' => RealEstateShop::price($dep['amount'], $currencies[$rcur] ?? [], $rcur), 'date' => $dep['paidOn'] ?? '']) }}</div>@endif</div>
                            @endif
                            @if (in_array($rs, ['refused', 'cancelled'], true) && !empty($r['answer']) && is_string($r['answer']))
                                <div class="mt-2 p-2 small" style="background:var(--ev-accent-soft);border-radius:10px"><strong class="d-block">{{ trans('lang.re_answer') }}</strong>{{ $r['answer'] }}</div>
                            @endif
                        </div>
                        @if ($rs === 'requested')
                            <form method="POST" action="{{ route('re.reservation.cancel', $rid) }}" class="ml-auto rps-cancel-form" onsubmit="return confirm({{ json_encode(trans('lang.re_cancel_confirm')) }})">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.re_cancel') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
