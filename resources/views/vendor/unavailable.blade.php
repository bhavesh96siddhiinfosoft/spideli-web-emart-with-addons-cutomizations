@include('layouts.app')
@include('layouts.header')
{{-- F106: a store made inactive by its vendor or Spideli (vendors/{id}.isActive false), or one of its products: not shown
     to customers until it is active again. --}}
<div class="siddhi-popular">
    <div class="container py-5 text-center" id="store_unavailable">
        <i class="feather-slash text-muted" style="font-size:48px"></i>
        <h3 class="font-weight-bold mt-3">{{ trans('lang.store_unavailable_title') }}</h3>
        <p class="text-muted mb-4">{{ trans('lang.store_unavailable_text') }}</p>
        <a href="{{ url('/') }}" class="btn btn-primary">{{ trans('lang.store_unavailable_home') }}</a>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
