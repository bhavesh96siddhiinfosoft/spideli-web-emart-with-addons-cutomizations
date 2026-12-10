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
        {{-- RE5 repairs (R11): the tenant's reports on this lease, and a new one while it is active --}}
        @php $tb = ['open' => 'warning', 'in_progress' => 'info', 'solved' => 'success', 'closed' => 'secondary']; @endphp
        <div class="spd-ev-panel" id="re_tickets_box">
            <div class="d-flex flex-wrap align-items-center mb-2" style="gap:8px">
                <h5 class="spd-ev-h mb-0">{{ trans('lang.re_tk_title') }}</h5>
            </div>
            <p class="small text-muted">{{ trans('lang.re_tk_help') }}</p>
            @if ($tkErrors)<div class="alert alert-danger" id="re_tk_errors"><ul class="mb-0">@foreach ($tkErrors as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
            @foreach ($tickets as $tid => $tk)
                @php $ts = Rent::ticketState($tk); @endphp
                <a href="{{ route('re.ticket', $tid) }}" class="d-flex flex-wrap align-items-center border-bottom py-2 text-dark re-ticket" id="tk_{{ $tid }}" style="gap:8px;text-decoration:none">
                    <span class="badge badge-{{ $tb[$ts] }}">{{ trans('lang.re_tk_st_' . $ts) }}</span>
                    <strong>{{ $tk['title'] ?? '' }}</strong>
                    <span class="small text-muted">{{ trans('lang.re_tk_kind_' . (($tk['kind'] ?? '') === 'complaint' ? 'complaint' : 'repair')) }}@if (($tk['urgency'] ?? '') === 'urgent') · <span class="text-danger">{{ trans('lang.re_tk_urgent') }}</span>@endif · {{ $day($tk['createdAt'] ?? null) }}</span>
                    <span class="ml-auto small">{{ trans('lang.re_tk_n_messages', ['n' => count((array)($tk['messages'] ?? []))]) }}</span>
                </a>
            @endforeach
            @if ($st === 'active')
                <details class="mt-3" id="re_tk_new" {{ session('re_tk_open') ? 'open' : '' }}><summary class="btn btn-outline-primary btn-sm">{{ trans('lang.re_tk_report') }}</summary>
                    <form method="POST" action="{{ route('re.rentals.report', $l['id']) }}" class="mt-3" id="re_tk_form">@csrf
                        <div class="form-row">
                            <div class="form-group col-md-4"><label for="tk_kind">{{ trans('lang.re_tk_kind') }} <span class="text-danger">*</span></label>
                                <select class="form-control" id="tk_kind" name="kind" required>
                                    <option value="repair" {{ old('kind') === 'complaint' ? '' : 'selected' }}>{{ trans('lang.re_tk_kind_repair') }}</option>
                                    <option value="complaint" {{ old('kind') === 'complaint' ? 'selected' : '' }}>{{ trans('lang.re_tk_kind_complaint') }}</option>
                                </select></div>
                            <div class="form-group col-md-8"><label for="tk_title">{{ trans('lang.re_tk_subject') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="tk_title" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="{{ trans('lang.re_tk_subject_ph') }}"></div>
                        </div>
                        <div class="form-group"><label for="tk_desc">{{ trans('lang.re_tk_description') }} <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="tk_desc" name="description" rows="4" maxlength="2000" required>{{ old('description') }}</textarea></div>
                        <div class="form-check mb-3"><input type="checkbox" class="form-check-input" id="tk_urgent" name="urgency" value="urgent" {{ old('urgency') === 'urgent' ? 'checked' : '' }}>
                            <label class="form-check-label" for="tk_urgent">{{ trans('lang.re_tk_urgent_label') }}</label></div>
                        @include('realestate._tk_photos', ['photosId' => 'tk_photos', 'max' => \App\Services\RealEstateRentShop::TICKET_PHOTOS, 'old' => (array)old('photos', [])])
                        <button type="submit" class="btn btn-primary mt-2" id="re_tk_send">{{ trans('lang.re_tk_send') }}</button>
                    </form>
                </details>
            @elseif (!$tickets)
                <p class="small text-muted mb-0" id="re_tk_none">{{ trans('lang.re_tk_none') }}</p>
            @endif
        </div>
    </div>
</div>
@include('layouts.footer')
@include('realestate._tk_photos_script')
@include('layouts.nav')
