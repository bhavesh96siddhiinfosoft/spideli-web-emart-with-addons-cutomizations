@include('layouts.app')
@include('layouts.header')
{{-- F5: a message at the end of a ticket purchase (or when an event cannot be shown). --}}
<div class="siddhi-popular">
    <div class="container">
        <div class="py-5">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="bg-white rounded shadow-sm text-center p-5" id="event_result">
                        <div class="mb-3" style="font-size:42px">{!! $ok ? '&#10004;' : '&#9888;' !!}</div>
                        <h3 class="font-weight-bold mb-2">{{ $ok ? trans('lang.event_result_ok') : trans('lang.event_result_ko') }}</h3>
                        <p class="text-muted mb-4">{{ $message }}</p>
                        @auth<a href="{{ route('my-tickets') }}" class="btn btn-primary mr-2">{{ trans('lang.event_my_tickets') }}</a>@endauth
                        <a href="{{ url('/') }}" class="btn btn-outline-primary">{{ trans('lang.event_back_to_events') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
