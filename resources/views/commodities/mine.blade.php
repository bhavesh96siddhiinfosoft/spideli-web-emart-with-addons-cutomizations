@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- My Commodities: my posts (status, interest count; withdraw while waiting / open; extend an open or expired one), my
     interests (what I proposed, whether Spideli chose it), my deals (made by Spideli: what I pay or receive; the buyer pays a
     deal "through Spideli" here; the other side is never named, C7). --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $stCls = ['waiting' => 'warning', 'open' => 'success', 'in_progress' => 'info', 'settled' => 'primary', 'cancelled' => 'secondary', 'expired' => 'secondary', 'refused' => 'danger'];
    $dlCls = ['awaiting_payment' => 'warning', 'agreed' => 'info', 'paid' => 'success', 'settled' => 'primary', 'cancelled' => 'secondary'];
    $inCls = ['new' => 'warning', 'chosen' => 'success', 'declined' => 'secondary'];
    $money = function ($v, $cur) use ($currencies) { $cur = strtoupper((string)$cur); return Shop::amount($v, $cur, $currencies[$cur] ?? []); };
@endphp
<style>
    .cm-tabs2 { display: flex; border-bottom: 1px solid #e9ecf5; margin-bottom: 20px; flex-wrap: wrap; }
    .cm-tabs2 a { padding: 12px 20px; font-weight: 600; color: #596780; position: relative; }
    .cm-tabs2 a.active { color: var(--ev-accent); }
    .cm-tabs2 a.active:after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ev-accent); }
    .cm-row { background: #fff; border: 1px solid #eef0f3; border-radius: 14px; padding: 16px 18px; margin-bottom: 12px; }
    .cm-row h6 { margin: 0 0 4px; font-weight: 700; }
    .cm-row .meta { font-size: 13px; color: #6b7280; }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:1000px">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap:10px">
            <h3 class="font-weight-bold mb-0">{{ trans('lang.cm_my') }}</h3>
            <div class="d-flex" style="gap:8px">
                <a href="{{ route('com.documents') }}" class="btn btn-outline-primary btn-sm">{{ trans('lang.cm_docs_title') }} <span class="badge badge-{{ ['approved' => 'success', 'pending' => 'warning', 'none' => 'secondary'][$docState] }}">{{ trans('lang.cm_docs_state_' . $docState) }}</span></a>
                <a href="{{ route('com.post') }}" class="btn btn-primary btn-sm"><i class="fa fa-plus mr-1"></i> {{ trans('lang.cm_post_button') }}</a>
            </div>
        </div>
        @if ($ok)<div class="alert alert-success" id="cm_ok">{{ $ok }}</div>@endif
        @if ($error)<div class="alert alert-danger" id="cm_error">{{ $error }}</div>@endif
        <div class="cm-tabs2">
            @foreach (['posts' => count($items), 'interests' => count($interests), 'deals' => count($deals)] as $k => $cnt)
                <a href="{{ route('com.mine', ['tab' => $k]) }}" class="{{ $tab === $k ? 'active' : '' }}" id="tab_{{ $k }}">{{ trans('lang.cm_tab_' . $k) }} ({{ $cnt }})</a>
            @endforeach
        </div>

        @if ($tab === 'posts')
            @forelse ($items as $id => $c)
                @php $st = in_array($c['status'] ?? '', Shop::STATUSES, true) ? $c['status'] : 'waiting'; $n = (int)$c['interestCount']; @endphp
                <div class="cm-row d-flex flex-wrap justify-content-between" style="gap:10px" id="post_{{ $id }}">
                    <div>
                        <h6><a href="{{ route('com.item', $id) }}">{{ $c['title'] ?? '' }}</a></h6>
                        <div class="meta">{{ $c['code'] ?? '' }} · {{ trans('lang.cm_side_' . ($c['section'] ?? 'available')) }} · {{ trans('lang.cm_kind_' . ($c['kind'] ?? 'product')) }}
                            @if (($c['kind'] ?? '') === 'product') · {{ Shop::qty($c['quantity'] ?? null) }} {{ $c['unit'] ?? '' }}@endif</div>
                        <div class="meta">{{ trans_choice('lang.cm_interested_count', $n, ['n' => $n]) }}@if (($c['validUntil'] ?? null) instanceof DateTimeInterface) · {{ trans('lang.cm_valid_until') }} {{ Shop::display($c['validUntil']) }}@endif</div>
                        @if ($st === 'refused' && ($c['refusedReason'] ?? '') !== '')<div class="small text-danger mt-1">{{ trans('lang.cm_refused_because', ['reason' => $c['refusedReason']]) }}</div>@endif
                        @if ($st === 'waiting')<div class="small text-muted mt-1">{{ trans('lang.cm_your_post_help_waiting') }}</div>@endif
                    </div>
                    <div class="text-right">
                        <span class="badge badge-{{ $stCls[$st] }} px-3 py-2">{{ trans('lang.cm_status_' . $st) }}</span>
                        <div class="mt-2 d-flex justify-content-end" style="gap:6px">
                            @if (in_array($st, \App\Services\CommoditiesShop::EDITABLE, true))<a href="{{ route('com.edit', $id) }}" class="btn btn-sm btn-outline-secondary" id="edit_{{ $id }}"><i class="fa fa-pencil"></i> {{ trans('lang.cm_edit') }}</a>@endif
                            {{-- Extend opens the edit form with a new date proposed (user, 16 Dec) --}}
                            @if (in_array($st, ['open', 'expired'], true))<a href="{{ route('com.edit', [$id, 'extend' => 1]) }}" class="btn btn-sm btn-outline-primary" id="extend_{{ $id }}">{{ trans('lang.cm_extend') }}</a>@endif
                            @if (in_array($st, ['waiting', 'open'], true))<form method="POST" action="{{ route('com.withdraw', $id) }}" onsubmit="return confirm({{ json_encode(trans('lang.cm_withdraw_confirm')) }})">@csrf<button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.cm_withdraw') }}</button></form>@endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5" id="cm_no_posts">{{ trans('lang.cm_no_posts') }}</div>
            @endforelse

        @elseif ($tab === 'interests')
            @forelse ($interests as $id => $in)
                @php $it = $in['item']; $is = in_array($in['status'] ?? '', ['new', 'chosen', 'declined'], true) ? $in['status'] : 'new'; $cur = $it['currency'] ?? ''; @endphp
                <div class="cm-row d-flex flex-wrap justify-content-between" style="gap:10px" id="int_{{ $id }}">
                    <div>
                        <h6>@if ($it && Shop::published($it))<a href="{{ route('com.item', $it['id']) }}">{{ $it['title'] ?? '' }}</a>@else{{ $it['title'] ?? ($in['itemCode'] ?? '') }}@endif</h6>
                        <div class="meta">{{ $in['itemCode'] ?? ($it['code'] ?? '') }}@if (is_numeric($in['price'] ?? null)) · {{ trans('lang.cm_your_price') }} {{ $money($in['price'], $cur) }}@endif
                            @if (is_numeric($in['quantity'] ?? null)) · {{ Shop::qty($in['quantity']) }} {{ $it['unit'] ?? '' }}@endif · {{ Shop::display($in['createdAt'] ?? null) }}</div>
                        @if (!empty($in['message']))<div class="meta">{{ $in['message'] }}</div>@endif
                    </div>
                    <span class="badge badge-{{ $inCls[$is] }} px-3 py-2 align-self-start">{{ trans('lang.cm_int_' . $is) }}</span>
                </div>
            @empty
                <div class="text-center text-muted py-5" id="cm_no_interests">{{ trans('lang.cm_no_interests') }}</div>
            @endforelse

        @else
            <p class="small text-muted">{{ trans('lang.cm_deals_help') }}</p>
            @forelse ($deals as $id => $d)
                @php $ds = Shop::dealState($d); $cur = $d['currency'] ?? ''; $seller = $d['role'] === 'seller'; $fee = (float)($d['fee']['amount'] ?? 0); $spideli = ($d['payment'] ?? '') === 'spideli'; @endphp
                <div class="cm-row d-flex flex-wrap justify-content-between" style="gap:10px" id="deal_{{ $id }}">
                    <div>
                        <h6>{{ $d['itemCode'] ?? '' }} · {{ $seller ? trans('lang.cm_you_sell') : trans('lang.cm_you_buy') }}</h6>
                        <div class="meta">{{ trans('lang.cm_deal_amount') }} <strong>{{ $money($d['amount'] ?? 0, $cur) }}</strong> · {{ $spideli ? trans('lang.cm_pay_spideli') : trans('lang.cm_pay_outside') }}</div>
                        @if ($seller)<div class="meta">{{ trans('lang.cm_fee') }} {{ $money($fee, $cur) }}@if ($spideli) · {{ trans('lang.cm_you_receive') }} {{ $money(max(0, (float)($d['amount'] ?? 0) - $fee), $cur) }}@elseif ($ds === 'settled') · {{ !empty($d['feeReceived']) ? trans('lang.cm_fee_paid') : trans('lang.cm_fee_to_pay') }}@endif</div>@endif
                        @if ($ds === 'cancelled' && !empty($d['refunded']) && !$seller)<div class="meta text-success">{{ trans('lang.cm_refunded', ['amount' => $money($d['refunded'], $cur)]) }}</div>@endif
                    </div>
                    <div class="text-right">
                        <span class="badge badge-{{ $dlCls[$ds] }} px-3 py-2">{{ trans('lang.cm_deal_' . $ds . ($ds === 'awaiting_payment' ? ($seller ? '_seller' : '_buyer') : '')) }}</span>
                        @if ($ds === 'awaiting_payment' && !$seller && $spideli)<div class="mt-2"><a href="{{ route('com.deal', $id) }}" class="btn btn-sm btn-primary" id="pay_{{ $id }}">{{ trans('lang.cm_pay_now') }}</a></div>@endif
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5" id="cm_no_deals">{{ trans('lang.cm_no_deals') }}</div>
            @endforelse
        @endif
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
