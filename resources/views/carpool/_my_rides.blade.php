{{-- Carpool: "My published rides" under the Publish a ride tab (user, 11 Dec): the signed-in driver's rides still to come or under
     way (CarpoolPublish::myRides). Needs $pub (null = signed out) and $currencies. --}}
@php use App\Services\CarpoolShop; use App\Services\RealEstateShop; @endphp
<h5 class="font-weight-bold mt-5 mb-3" id="cp_my_rides">{{ trans('lang.cp_my_published_rides') }}</h5>
@if (!$pub)
    <div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_my_rides_login">{{ trans('lang.cp_my_rides_login') }}</div>
@else
    @forelse ($pub['myRides'] as $rid => $ride)
        @php
            $pts = CarpoolShop::points($ride);
            $code = strtoupper((string)($ride['currency'] ?? ''));
            $st = ($ride['status'] ?? '') === 'ongoing' ? 'ongoing' : 'published';
        @endphp
        <a href="{{ route('carpool.ride', ['id' => $rid]) }}" class="cp-ride cp-my-ride" id="myride_{{ $rid }}">
            <div class="d-flex justify-content-between align-items-start" style="gap:12px">
                <div>
                    <div class="cp-time">{{ CarpoolShop::display($ride['departureAt'] ?? null, 'H:i') }} <small class="text-muted font-weight-normal">{{ CarpoolShop::display($ride['departureAt'] ?? null, 'D d M Y') }}</small>
                        <span class="badge badge-pill ml-1" style="background:{{ $st === 'ongoing' ? '#dcfce7;color:#166534' : '#eef2ff;color:#3730a3' }}">{{ trans('lang.cp_ride_status_' . $st) }}</span></div>
                    <div class="cp-route mt-1">{{ $pts[0]['name'] }} <i class="fa fa-long-arrow-right"></i> {{ $pts[count($pts) - 1]['name'] }}</div>
                    <div class="small text-muted mt-1">
                        @if (count($pts) > 2){{ trans('lang.cp_via', ['places' => implode(', ', array_column(array_slice($pts, 1, -1), 'name'))]) }} · @endif
                        {{ trans('lang.cp_seats_booked', ['b' => (int)($ride['bookedSeats'] ?? 0), 't' => (int)($ride['totalSeats'] ?? 0)]) }}
                        @if (!empty($ride['vehicle']['makeName'])) · {{ trim(($ride['vehicle']['makeName'] ?? '') . ' ' . ($ride['vehicle']['modelName'] ?? '')) }}@endif
                    </div>
                </div>
                <div class="text-right"><div class="cp-price">{{ RealEstateShop::price($ride['pricePerSeat'] ?? 0, $currencies[$code] ?? [], $code) }}</div><div class="small text-muted">{{ trans('lang.cp_per_seat') }}</div></div>
            </div>
        </a>
    @empty
        <div class="text-muted p-4 text-center bg-white" style="border-radius:16px" id="cp_my_rides_none">{{ trans('lang.cp_my_rides_none') }}</div>
    @endforelse
    <p class="small text-muted mt-2">{{ trans('lang.cp_my_rides_app') }}</p>
@endif
