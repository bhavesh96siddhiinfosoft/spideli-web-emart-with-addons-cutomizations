{{-- #114: the subscription plans a provider sells (provider_subscription_plans, enabled), on the provider's page and on the page of
     their services. Since 23 Dec (user) the same layout and flow as a store's plans (partials/store_subscriptions): the wallet buys at
     once, any other method goes through the wallet top-up, one active plan per provider. Hidden when there are none.
     The page calls spideliProviderPlans(providerId) once the layout's footer is loaded. --}}
<div id="provider-plans" class="mb-4" style="display:none;">
    <div class="bg-white rounded shadow-sm p-3">
        <h5 class="font-weight-bold mb-1">{{ trans('lang.provider_sub_plans_from') }}</h5>
        <p class="text-muted small mb-3">{{ trans('lang.provider_sub_plans_from_intro') }}</p>
        <div id="provider-plans-status" class="alert" style="display:none;"></div>
        <div id="provider-plans-current" class="mb-3" style="display:none;">
            <div class="p-3 rounded border">
                <h6 class="font-weight-bold mb-1">{{ trans('lang.provider_sub_plan_current') }}</h6>
                <div id="provider-plans-current-list"></div>
            </div>
        </div>
        <div id="provider-plans-list" class="row"></div>
    </div>
</div>
@include('partials.plan_card')
<script type="text/javascript">
    var spdPlans = {providerId: '', list: [], held: {list: [], until: null}, wallet: 0};

    async function spdPlansCustomer() {
        var both = await Promise.all([spideliPlanSubscriptions('provider_subscriptions', 'providerId', spdPlans.providerId), spideliPlanWallet()]);
        spdPlans.held = both[0];
        spdPlans.wallet = both[1];
    }

    /* The price in the currency of the plan's region, as it is charged. */
    function spdPlanPrice(plan) {
        return formatCurrency(parseFloat(plan.price || 0) || 0, plan.spdCurrency);
    }

    function spdPlansDraw() {
        $('#provider-plans-current-list').html(spideliHeldPlansHtml(spdPlans.held));
        $('#provider-plans-current').toggle(spdPlans.held.list.length > 0);
        $('#provider-plans-list').html(spdPlans.list.map(function (plan) {
            return spideliPlanCard({plan: plan, priceText: spdPlanPrice(plan), wallet: spdPlans.wallet, held: spdPlans.held, buyClass: 'provider-subscribe-btn', topupClass: 'provider-topup-btn'});
        }).join(''));
    }

    function spdPlansStatus(message, isError) {
        $('#provider-plans-status').text(message).removeClass('alert-success alert-danger').addClass(isError ? 'alert-danger' : 'alert-success').show();
    }

    async function spideliProviderPlans(providerId) {
        if (!providerId) {
            return;
        }
        var snapshots = await firebase.firestore().collection('provider_subscription_plans').where('providerId', '==', providerId).where('isEnable', '==', true).get();
        var plans = snapshots.docs.map(function (doc) { var p = doc.data(); p.id = p.id || doc.id; return p; })
            .filter(function (p) { return /^[A-Za-z0-9_-]{8,64}$/.test(p.id) && parseFloat(p.price) > 0; });
        if (!plans.length) {
            return;
        }
        plans.sort(function (a, b) { return (parseFloat(a.price) || 0) - (parseFloat(b.price) || 0); });
        spdPlans.providerId = providerId;
        spdPlans.list = plans;
        await Promise.all([spdPlansCustomer()].concat(plans.map(async function (plan) {
            plan.expiryDay = String(plan.expiryDay) === '365' ? '365' : '30';   // as the server charges it
            plan.spdCurrency = (await getCurrencyForStore({regionId: plan.regionId})) || {};
        })));
        spdPlansDraw();
        $('#provider-plans').show();
    }

    /* A native listener: this script runs before the footer loads jQuery. */
    document.addEventListener('click', async function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.provider-subscribe-btn, .provider-topup-btn') : null;
        var plan = button && spdPlans.list.find(function (p) { return p.id === button.getAttribute('data-id'); });
        if (!plan || spdPlans.held.list.length) {
            return;
        }
        if (button.classList.contains('provider-topup-btn')) {
            spideliPlanTopUp(plan, spdPlans.wallet);
            return;
        }
        if (!window.confirm(@json(trans('lang.subscription_confirm')).replace(':plan', function () { return plan.title || ''; }).replace(':price', function () { return spdPlanPrice(plan); }))) {
            return;
        }
        $('.provider-subscribe-btn').prop('disabled', true);
        jQuery('#overlay').show();
        try {
            await purchaseProviderPlanFromWallet(plan);
            spdPlansStatus(@json(trans('lang.provider_sub_purchased')), false);
        } catch (err) {
            spdPlansStatus(spideliPlanRefusal(err), true);
        }
        try {
            await spdPlansCustomer();   // the plan and the balance as they are now, bought or not
            spdPlansDraw();
        } catch (e) {
            console.error('provider plans', e);
        }
        jQuery('#overlay').hide();
    });
</script>
