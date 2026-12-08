@include('layouts.app')
@include('layouts.header')
{{-- Real Estate: a message when a property cannot be shown (as events.result). --}}
<div class="siddhi-popular">
    <div class="container">
        <div class="py-5">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="bg-white rounded shadow-sm text-center p-5" id="re_result">
                        <div class="mb-3" style="font-size:42px">{!! $ok ? '&#10004;' : '&#9888;' !!}</div>
                        <p class="text-muted mb-4">{{ $message }}</p>
                        @auth<a href="{{ route('re.my-requests') }}" class="btn btn-primary mr-2">{{ trans('lang.re_my_requests') }}</a>@endauth
                        <a href="{{ url('/') }}" class="btn btn-outline-primary">{{ trans('lang.re_back_to_properties') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
