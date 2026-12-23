{{-- The plan card and the "one active plan per seller" rule (user, 23 Dec), shared by the plans of a store (partials/store_subscriptions)
     and of a service provider (provider_subscription/plans_block), so both look and work the same. Functions only. --}}
@once
<script type="text/javascript">
    function spideliPlanEsc(value) {
        return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function spideliPlanDate(value) {
        if (!value) {
            return null;
        }
        var date = typeof value.toDate === 'function' ? value.toDate() : new Date(value);
        return isNaN(date.getTime()) ? null : date;
    }

    /* The customer's active plans among their subscriptions with one seller: {list, until}. until = the day the last one
     * ends, null when one never ends. Cancelled and expired ones do not count. The server applies the same rule. */
    function spideliHeldPlans(subscriptions) {
        var held = {list: [], until: null}, never = false;
        subscriptions.forEach(function (s) {
            var end = spideliPlanDate(s.expiryDate);
            if ((s.status || 'active') === 'cancelled' || (end !== null && end.getTime() <= Date.now())) {
                return;
            }
            held.list.push(s);
            never = never || end === null;
            if (end !== null && (held.until === null || end > held.until)) {
                held.until = end;
            }
        });
        if (never) {
            held.until = null;
        }
        return held;
    }

    function spideliHeldPlansHtml(held) {
        return held.list.map(function (s) {
            var end = spideliPlanDate(s.expiryDate);
            return '<p class="mb-0">' + spideliPlanEsc((s.plan || {}).title || '') + '</p><p class="mb-0 small">' + spideliPlanEsc(end === null
                ? @json(trans('lang.subscription_never_expires')) : @json(trans('lang.subscription_expires_on')) + ' ' + end.toDateString()) + '</p>';
        }).join('');
    }

    /* o: {plan, priceText, wallet, held, buyClass, topupClass} */
    function spideliPlanCard(o) {
        var plan = o.plan, id = spideliPlanEsc(plan.id);
        var current = o.held.list.some(function (s) { return String(s.planId) === String(plan.id); });
        var affordable = o.wallet >= (parseFloat(plan.price || 0) || 0);
        /* expiryDay is days; "-1" means it never expires */
        var duration = String(plan.expiryDay) === '-1' ? @json(trans('lang.subscription_never_expires')) : plan.expiryDay + ' ' + @json(trans('lang.subscription_days'));
        var points = (Array.isArray(plan.plan_points) ? plan.plan_points : []).filter(function (p) { return String(p || '').trim() !== ''; });
        var button = '';
        if (cuser_id == '') {
            button = '<a href="{{ route('login') }}" class="btn btn-outline-primary btn-block">' + spideliPlanEsc(@json(trans('lang.store_subscription_sign_in'))) + '</a>';
        } else if (current) {
            button = '<button type="button" class="btn btn-outline-success btn-block" disabled>' + spideliPlanEsc(@json(trans('lang.subscription_current_button'))) + '</button>';
        } else if (o.held.list.length) {
            button = '<p class="small text-muted mb-0 spideli-plan-blocked">' + spideliPlanEsc(o.held.until === null ? @json(trans('lang.subscription_other_never'))
                : @json(trans('lang.subscription_other_until')).replace(':date', o.held.until.toDateString())) + '</p>';
        } else {
            /* The wallet buys it outright when there is enough in it; any other method goes through the top-up screen (every
             * gateway of the region) and the subscription finishes by itself on the way back. */
            if (affordable) {
                button += '<button type="button" class="btn btn-primary btn-block ' + o.buyClass + '" data-id="' + id + '">' + spideliPlanEsc(@json(trans('lang.subscription_pay_with_wallet'))) + '</button>';
            }
            button += '<button type="button" class="btn btn-outline-primary btn-block ' + o.topupClass + '" data-id="' + id + '">' +
                spideliPlanEsc(affordable ? @json(trans('lang.store_subscription_other_method')) : @json(trans('lang.store_subscription_topup_and_pay'))) + '</button>';
            if (!affordable) {
                button += '<p class="small text-muted mt-2 mb-0">' + spideliPlanEsc(@json(trans('lang.subscription_insufficient'))) + '</p>';
            }
        }
        return '<div class="col-md-4 mb-3"><div class="p-3 rounded border h-100 d-flex flex-column' + (current ? ' border-success' : '') + '">' +
            (current ? '<span class="badge badge-success align-self-start mb-2">' + spideliPlanEsc(@json(trans('lang.subscription_current_badge'))) + '</span>' : '') +
            (plan.photo ? '<img alt="" src="' + spideliPlanEsc(plan.photo) + '" class="img-fluid rounded mb-3" style="max-height:140px;" onerror="this.remove()">' : '') +
            '<h6 class="font-weight-bold mb-1">' + spideliPlanEsc(plan.title) + '</h6>' +
            '<p class="text-muted small mb-2" style="white-space:pre-wrap">' + spideliPlanEsc(plan.description) + '</p>' +
            (points.length ? '<ul class="small text-muted pl-3 mb-2">' + points.map(function (p) { return '<li>' + spideliPlanEsc(p) + '</li>'; }).join('') + '</ul>' : '') +
            '<div class="mt-auto"><h5 class="font-weight-bold mb-1">' + spideliPlanEsc(o.priceText) + '</h5>' +
            '<p class="text-muted small mb-3">' + spideliPlanEsc(duration) + '</p>' + button + '</div></div></div>';
    }

    /* Why a purchase was refused, from the server's code. Without an answer the purchase may have gone through, so that
     * text never says that nothing was taken. */
    function spideliPlanRefusal(err) {
        return {
            INSUFFICIENT: @json(trans('lang.subscription_failed_balance')),
            PRICE_CHANGED: @json(trans('lang.store_subscription_refresh')),
            GONE: @json(trans('lang.store_subscription_refresh')),
            HELD: @json(trans('lang.store_subscription_held')),
            OWN: @json(trans('lang.provider_sub_own_plan')),
            FAILED: @json(trans('lang.subscription_failed'))
        }[err && err.message] || @json(trans('lang.store_subscription_no_answer'));
    }

    async function spideliPlanWallet() {
        if (cuser_id == '') {
            return 0;
        }
        var snapshot = await firebase.firestore().collection('users').doc(cuser_id).get();
        return snapshot.exists ? (parseFloat(snapshot.data().wallet_amount || 0) || 0) : 0;
    }

    async function spideliPlanSubscriptions(collection, sellerField, sellerId) {
        if (cuser_id == '') {
            return spideliHeldPlans([]);
        }
        var snapshots = await firebase.firestore().collection(collection).where(sellerField, '==', sellerId).where('customerId', '==', cuser_id).get();
        return spideliHeldPlans(snapshots.docs.map(function (doc) { return doc.data(); }));
    }

    /* Only the shortfall is topped up; the plan is remembered and bought on the way back. */
    function spideliPlanTopUp(plan, wallet) {
        saveStoreSubscriptionIntent(plan, window.location.href);
        var price = parseFloat(plan.price || 0) || 0, owing = Math.max(0, price - wallet);
        window.location.href = "{{ route('transactions') }}" + '?topup=' + encodeURIComponent((owing > 0 ? owing : price).toFixed(2)) + '&for=' + encodeURIComponent(plan.title || '');
    }
</script>
@endonce
