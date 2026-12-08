@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate: the customer's requests (visit, rent, buy), with the answer of the owner or the agency; Cancel while
     a request is still new. --}}
@php
    use App\Services\RealEstateShop;
    $badge = ['new' => 'warning', 'in_progress' => 'info', 'visit_planned' => 'primary', 'done' => 'success', 'refused' => 'danger', 'cancelled' => 'secondary'];
@endphp
<div class="siddhi-popular">
    <div class="container py-5">
        <h3 class="font-weight-bold mb-4">{{ trans('lang.re_my_requests') }}</h3>
        @if ($ok)<div class="alert alert-success" id="re_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="re_error">{{ $error }}</div>@endif
        @forelse ($rows as $id => $r)
            @php
                $st = array_key_exists($r['status'] ?? '', $badge) ? $r['status'] : 'new';
                $kind = in_array($r['kind'] ?? '', RealEstateShop::KINDS, true) ? $r['kind'] : 'visit';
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
                            @if (!empty($prop['published']))<a href="{{ route('re.property', $r['propertyId']) }}">{{ $prop['title'] ?? '' }}</a>@else{{ $prop['title'] ?? '' }}@endif
                        </h6>
                        <div class="small text-muted">{{ $prop['city'] ?? '' }} · {{ trans('lang.re_sent_on') }} {{ ($r['createdAt'] ?? null) instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($r['createdAt'])->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') : '' }}</div>
                        @if (!empty($r['preferredSlots']) && is_array($r['preferredSlots']))
                            <div class="small mt-1">{{ trans('lang.re_preferred_slots') }}: {{ implode(' / ', array_map(function ($s) { return is_array($s) ? trim(($s['date'] ?? '') . ' ' . ($s['time'] ?? '')) : ''; }, $r['preferredSlots'])) }}</div>
                        @endif
                        @if (isset($r['offeredPrice']) && is_numeric($r['offeredPrice']))
                            <div class="small mt-1">{{ trans('lang.re_offered_price') }}: {{ RealEstateShop::price($r['offeredPrice'], $currencies[$cur] ?? [], $cur) }}</div>
                        @endif
                        @if (!empty($r['message']) && is_string($r['message']))<div class="small text-muted mt-1" style="white-space:pre-line">{{ $r['message'] }}</div>@endif
                        @if ($ans)
                            <div class="mt-2 p-2" style="background:var(--ev-accent-soft);border-radius:10px">
                                <strong class="small d-block">{{ trans('lang.re_answer') }}</strong>
                                @if (!empty($ans['text']) && is_string($ans['text']))<div class="small" style="white-space:pre-line">{{ $ans['text'] }}</div>@endif
                                @if (($ans['visitAt'] ?? null) instanceof DateTimeInterface)<div class="small">{{ trans('lang.re_visit_at') }}: {{ $ans['visitAt']->setTimezone(new DateTimeZone(config('app.timezone')))->format('d M Y, H:i') }}</div>@endif
                            </div>
                        @endif
                    </div>
                    @if ($st === 'new')
                        <form method="POST" action="{{ route('re.cancel', $id) }}" class="ml-auto re-cancel-form" onsubmit="return confirm({{ json_encode(trans('lang.re_cancel_confirm')) }})">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.re_cancel') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center py-5" id="re_no_requests">
                <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                <p class="text-muted mt-3">{{ trans('lang.re_no_requests') }}</p>
                <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.re_browse') }}</a>
            </div>
        @endforelse
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
