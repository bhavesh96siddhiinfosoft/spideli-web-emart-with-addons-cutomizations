@include('layouts.app')
@include('layouts.header')
{{-- #114: the end of a provider subscription purchase, in the site's layout since 23 Dec (user). --}}
<style>
    .psub-result { max-width: 560px; margin: 0 auto; background: #fff; border: 1px solid #e9ecef; border-radius: 12px; padding: 40px 28px; text-align: center; }
    .psub-icon { width: 68px; height: 68px; border-radius: 50%; margin: 0 auto 18px; display: flex; align-items: center; justify-content: center; font-size: 32px; color: #fff; }
</style>
<div class="siddhi-popular">
    <div class="container py-5">
        <div class="psub-result">
            <div class="psub-icon {{ $ok ? 'bg-success' : 'bg-danger' }}"><i class="fa {{ $ok ? 'fa-check' : 'fa-exclamation' }}"></i></div>
            <h3 class="font-weight-bold mb-2">{{ $ok ? trans('lang.provider_sub_success_title') : trans('lang.provider_sub_failed_title') }}</h3>
            <p class="text-muted mb-4">{{ $message }}</p>
            <a href="{{ route('subscription.plans') }}" class="btn btn-primary mb-2">{{ trans('lang.provider_sub_my_subscriptions') }}</a>
            <a href="{{ url('/') }}" class="btn btn-outline-secondary mb-2">{{ trans('lang.provider_sub_home') }}</a>
        </div>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
