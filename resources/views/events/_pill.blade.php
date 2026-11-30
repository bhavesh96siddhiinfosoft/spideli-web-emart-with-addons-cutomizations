{{-- F5: the event's status as customers see it. Needs $state. --}}
@php
    $cls = ['available' => 'badge-success', 'almost_sold_out' => 'badge-warning', 'sold_out' => 'badge-danger', 'canceled' => 'badge-dark',
        'postponed' => 'badge-info', 'ended' => 'badge-secondary'][$state] ?? 'badge-secondary';
@endphp
<span class="badge {{ $cls }} event-pill">{{ trans('lang.event_state_' . $state) }}</span>
