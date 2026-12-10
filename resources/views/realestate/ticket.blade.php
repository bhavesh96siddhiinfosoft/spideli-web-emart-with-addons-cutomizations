@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE5 repairs (R11): one of the tenant's reports: what they reported (photos, urgent), the status the agency /
     landlord sets, the messages; reply (text and photos; a "solved" report opens again) or close it. --}}
@php
    use App\Services\RealEstateRentShop as Rent;
    $st = Rent::ticketState($t);
    $tb = ['open' => 'warning', 'in_progress' => 'info', 'solved' => 'success', 'closed' => 'secondary'];
    $when = function ($v) { return $v instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($v)->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') : ''; };
    $photos = function ($list) { return array_values(array_filter((array)$list, function ($u) { return is_string($u) && preg_match(Rent::PROOF, $u); })); };
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        @if (preg_match(Rent::DOC, (string)($t['leaseId'] ?? '')))<a href="{{ route('re.rentals.show', $t['leaseId']) }}" class="small">&larr; {{ $t['propertyTitle'] ?? '' }}</a>@endif
        <div class="d-flex flex-wrap align-items-center mt-2 mb-1" style="gap:10px">
            <h3 class="font-weight-bold mb-0">{{ $t['title'] ?? '' }}</h3>
            <span class="badge badge-{{ $tb[$st] }}" id="re_tk_status">{{ trans('lang.re_tk_st_' . $st) }}</span>
        </div>
        <p class="text-muted small mb-4">{{ trans('lang.re_tk_kind_' . (($t['kind'] ?? '') === 'complaint' ? 'complaint' : 'repair')) }}@if (($t['urgency'] ?? '') === 'urgent') · <span class="text-danger">{{ trans('lang.re_tk_urgent') }}</span>@endif · {{ trans('lang.re_tk_reported_on', ['date' => $when($t['createdAt'] ?? null)]) }}</p>
        @if ($ok)<div class="alert alert-success" id="re_rent_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="re_rent_error">{{ $error }}</div>@endif
        <div class="spd-ev-panel mb-3" id="re_tk_report">
            <div style="white-space:pre-line">{{ $t['description'] ?? '' }}</div>
            @if ($photos($t['photos'] ?? []))<div class="d-flex flex-wrap mt-2" style="gap:8px">@foreach ($photos($t['photos']) as $u)<a href="{{ $u }}" target="_blank" rel="noopener"><img src="{{ $u }}" alt="" style="width:96px;height:72px;object-fit:cover;border-radius:8px"></a>@endforeach</div>@endif
        </div>
        <div class="spd-ev-panel mb-3" id="re_tk_thread">
            <h5 class="spd-ev-h">{{ trans('lang.re_tk_messages') }}</h5>
            @forelse ((array)($t['messages'] ?? []) as $m)
                @php $by = in_array($m['by'] ?? '', ['tenant', 'agency', 'owner', 'admin'], true) ? $m['by'] : 'tenant'; @endphp
                <div class="p-2 mb-2 re-tk-msg re-tk-msg-{{ $by }}" style="border-radius:10px;{{ $by === 'tenant' ? 'background:var(--ev-accent-soft);margin-left:15%' : 'background:#f3f4f6;margin-right:15%' }}">
                    <div class="small text-muted mb-1"><strong>{{ $by === 'tenant' ? trans('lang.re_tk_you') : trans('lang.re_tk_by_' . $by) }}</strong>@if ($by !== 'tenant' && !empty($m['name'])) · {{ $m['name'] }}@endif · {{ $when($m['at'] ?? null) }}</div>
                    @if (!empty($m['text']))<div style="white-space:pre-line">{{ $m['text'] }}</div>@endif
                    @if ($photos($m['photos'] ?? []))<div class="d-flex flex-wrap mt-1" style="gap:6px">@foreach ($photos($m['photos']) as $u)<a href="{{ $u }}" target="_blank" rel="noopener"><img src="{{ $u }}" alt="" style="width:72px;height:54px;object-fit:cover;border-radius:6px"></a>@endforeach</div>@endif
                </div>
            @empty
                <p class="small text-muted" id="re_tk_no_messages">{{ trans('lang.re_tk_no_messages') }}</p>
            @endforelse
            @if ($st !== 'closed')
                <form method="POST" action="{{ route('re.ticket.reply', $t['id']) }}" class="mt-3" id="re_tk_reply_form">@csrf
                    <div class="form-group"><label for="tk_text">{{ trans('lang.re_tk_write') }}</label>
                        <textarea class="form-control" id="tk_text" name="text" rows="3" maxlength="2000">{{ old('text') }}</textarea></div>
                    @include('realestate._tk_photos', ['photosId' => 'tk_reply_photos', 'max' => Rent::MESSAGE_PHOTOS, 'old' => (array)old('photos', [])])
                    <div class="d-flex flex-wrap align-items-center mt-2" style="gap:8px">
                        <button type="submit" class="btn btn-primary" id="re_tk_reply">{{ trans('lang.re_tk_reply') }}</button>
                        @if ($st === 'solved')<span class="small text-muted">{{ trans('lang.re_tk_reply_reopens') }}</span>@endif
                    </div>
                </form>
                <form method="POST" action="{{ route('re.ticket.close', $t['id']) }}" class="mt-3" id="re_tk_close_form" onsubmit="return confirm({{ json_encode(trans('lang.re_tk_close_confirm')) }})">@csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">{{ trans('lang.re_tk_close') }}</button></form>
            @else
                <p class="small text-muted mb-0" id="re_tk_closed_note">{{ trans('lang.re_tk_closed_note', ['date' => $when($t['closedAt'] ?? null)]) }}</p>
            @endif
        </div>
    </div>
</div>
@include('layouts.footer')
@include('realestate._tk_photos_script')
@include('layouts.nav')
