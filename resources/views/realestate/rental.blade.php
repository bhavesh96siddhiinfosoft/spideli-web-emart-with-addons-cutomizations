@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE5: one lease of the tenant: the terms, the deposit (recorded only, paid outside Spideli), Accept / Refuse
     while it waits for them, and every month's rent (pay, declare paid outside, or its state). --}}
@php
    use App\Services\RealEstateRentShop as Rent;
    use App\Services\RealEstateShop;
    $st = Rent::leaseState($l);
    $cur = strtoupper((string)($l['currency'] ?? ''));
    $money = function ($v) use ($l, $cur) { return RealEstateShop::price($v, $l['currencyData'] ?? [], $cur); };
    $day = function ($v) { return $v instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($v)->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y') : ''; };
    $lb = ['pending' => 'warning', 'active' => 'success', 'refused' => 'danger', 'ended' => 'secondary', 'cancelled' => 'secondary'];
    $rb = ['due' => 'warning', 'late' => 'danger', 'declared' => 'info', 'paid' => 'success'];
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <a href="{{ route('re.rentals') }}" class="small">&larr; {{ trans('lang.re_my_rentals') }}</a>
        <div class="d-flex flex-wrap align-items-center mt-2 mb-4" style="gap:10px">
            <h3 class="font-weight-bold mb-0">{{ $l['propertyTitle'] ?? '' }}</h3>
            <span class="badge badge-{{ $lb[$st] }}" id="re_lease_status">{{ trans('lang.re_rent_lease_' . $st) }}</span>
        </div>
        @if ($ok)<div class="alert alert-success" id="re_rent_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="re_rent_error">{{ $error }}</div>@endif
        <div class="row">
            <div class="col-lg-5 mb-4">
                <div class="spd-ev-panel" id="re_lease_terms">
                    <h5 class="spd-ev-h">{{ trans('lang.re_rent_terms') }}</h5>
                    <dl class="row small mb-0">
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_rent') }}</dt><dd class="col-6">{{ $money($l['rent'] ?? 0) }}</dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_charges') }}</dt><dd class="col-6">{{ $money($l['charges'] ?? 0) }}</dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_each_month') }}</dt><dd class="col-6 font-weight-bold">{{ $money((float)($l['rent'] ?? 0) + (float)($l['charges'] ?? 0)) }}</dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_due_day') }}</dt><dd class="col-6">{{ max(1, min(28, (int)($l['dueDay'] ?? 1))) }}</dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_deposit') }}</dt><dd class="col-6">{{ $money($l['deposit'] ?? 0) }}<div class="text-muted">{{ trans('lang.re_rent_deposit_outside') }}</div></dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_from') }}</dt><dd class="col-6">{{ $day($l['startDate'] ?? null) }}</dd>
                        <dt class="col-6 font-weight-normal text-muted">{{ trans('lang.re_rent_to') }}</dt><dd class="col-6">{{ ($l['endDate'] ?? null) instanceof DateTimeInterface ? $day($l['endDate']) : trans('lang.re_rent_no_end') }}</dd>
                    </dl>
                    @if (!empty($l['document']['url']) && is_string($l['document']['url']) && preg_match('#^https://#', $l['document']['url']))
                        <a href="{{ $l['document']['url'] }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm mt-3"><i class="fa fa-file-pdf-o mr-1"></i>{{ trans('lang.re_rent_document') }}</a>
                    @endif
                    @if ($st === 'pending')
                        <div class="mt-4 p-3" style="background:var(--ev-accent-soft);border-radius:10px" id="re_lease_answer">
                            <p class="small mb-2">{{ trans('lang.re_rent_accept_help') }}</p>
                            <form method="POST" action="{{ route('re.rentals.answer', $l['id']) }}" class="d-flex flex-wrap" style="gap:8px">@csrf
                                <button type="submit" name="decision" value="accept" class="btn btn-primary btn-sm" id="re_lease_accept">{{ trans('lang.re_rent_accept') }}</button>
                                <button type="submit" name="decision" value="refuse" class="btn btn-outline-danger btn-sm" id="re_lease_refuse" onclick="return confirm({{ json_encode(trans('lang.re_rent_refuse_confirm')) }})">{{ trans('lang.re_rent_refuse') }}</button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
            <div class="col-lg-7 mb-4">
                <div class="spd-ev-panel">
                    <h5 class="spd-ev-h">{{ trans('lang.re_rent_rents') }}</h5>
                    @forelse ($l['rents'] as $rid => $r)
                        @php $rs = Rent::rentState($r); @endphp
                        <div class="d-flex flex-wrap align-items-center border-bottom py-2 re-rent" id="rent_{{ $rid }}" style="gap:8px">
                            <div class="flex-grow-1">
                                <strong>{{ $r['period'] ?? '' }}</strong> <span class="badge badge-{{ $rb[$rs] }}">{{ trans('lang.re_rent_st_' . $rs) }}</span>
                                <div class="small text-muted">{{ trans('lang.re_rent_due_on', ['date' => Rent::dueText($r, $l)]) }}
                                    @if ($rs === 'paid') · {{ trans(($r['paidVia'] ?? '') === 'outside' ? 'lang.re_rent_paid_outside_on' : 'lang.re_rent_paid_on', ['date' => $day($r['paidAt'] ?? null)]) }}@endif</div>
                                @if ($rs === 'declared')<div class="small">{{ trans('lang.re_rent_declared_wait') }}</div>@endif
                                @if (!empty($r['rejectReason']) && is_string($r['rejectReason']) && $rs !== 'paid')<div class="small text-danger">{{ trans('lang.re_rent_rejected', ['reason' => $r['rejectReason']]) }}</div>@endif
                            </div>
                            <div class="font-weight-bold">{{ $money($r['amount'] ?? 0) }}</div>
                            @if (in_array($rs, Rent::UNPAID, true))<a href="{{ route('re.rent', $rid) }}" class="btn btn-primary btn-sm re-pay">{{ trans('lang.re_rent_pay') }}</a>@endif
                        </div>
                    @empty
                        <p class="small text-muted mb-0" id="re_no_rents">{{ $st === 'active' ? trans('lang.re_rent_none_yet') : trans('lang.re_rent_none') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
