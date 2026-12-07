{{-- F51 (client, 7 Dec 2026): at sign-up, the user accepts this app's Terms and Conditions and Privacy Policy (the admin
     writes one per app; an empty one = the Customers text). Param: $for (customer, store, provider). Script: js/spideli-legal.js --}}
<div class="form-group spideli-accept-terms text-left" data-for="{{ $for }}" data-close="{{ trans('lang.legal_close') }}">
    <div style="display:flex;align-items:flex-start;gap:8px;">
    <input type="checkbox" id="accept_terms" class="filled-in" style="margin-top:4px;flex-shrink:0;">
    <label for="accept_terms" class="mb-0">{!! trans('lang.accept_terms_html', [
        'terms' => '<a href="#" data-legal="terms">' . e(trans('lang.legal_terms')) . '</a>',
        'privacy' => '<a href="#" data-legal="privacy">' . e(trans('lang.legal_privacy')) . '</a>',
    ]) !!}</label>
    </div>
    <div class="accept-terms-error text-danger small" style="display:none">{{ trans('lang.accept_terms_required') }}</div>
</div>
<script src="{{ asset('js/spideli-legal.js') }}?v=1"></script>
