{{--
    Subscriptions a STORE sells to its own customers.

    Document 1 point 19 - the restaurant selling a monthly bread delivery.
    Specified in the store repo's docs/APP-SPEC-STORE.md section 4, which the
    store and admin panels already implement. This is the customer half: until
    now a store could create a plan and nobody could buy it.

    THIS IS THE THIRD SUBSCRIPTION SYSTEM AND MUST NOT TOUCH THE OTHER TWO.
    The platform's own plans live in `subscription_plans` and write
    subscriptionPlanId / subscription_plan / subscriptionExpiryDate onto the
    customer. A store's plans live in their own collections and write nothing
    onto the customer document at all - a customer can hold a platform history
    plan and a bakery's bread plan at the same time, and one pair of fields
    cannot hold both.

    Included by the store page. Renders nothing at all for a store with no
    plans, which is every store today.
--}}
<div id="store_subscriptions" class="mb-4" style="display:none;">
    <div class="bg-white rounded shadow-sm p-3">
        <h5 class="font-weight-bold mb-1">{{ trans('lang.store_subscriptions_title') }}</h5>
        <p class="text-muted small mb-3">{{ trans('lang.store_subscriptions_intro') }}</p>

        <div id="store_subscription_status" class="alert" style="display:none;"></div>

        <div id="store_subscription_current" class="mb-3" style="display:none;">
            <div class="p-3 rounded border">
                <h6 class="font-weight-bold mb-1">{{ trans('lang.store_subscription_current') }}</h6>
                <div id="store_subscription_current_list"></div>
            </div>
        </div>

        <div id="store_subscription_plans" class="row"></div>
    </div>
</div>

@include('partials.plan_card')
<script type="text/javascript">
    /* The store whose page this is, its plans, and what the customer already
     * holds from it. Read once on load. */
    var storeSubscriptionPlans = {};
    var storeSubscriptionCurrency = null;
    var storeSubscriptionHeld = {list: [], until: null};   // the customer's active plans with this store
    var storeSubscriptionVendor = null;
    var storeSubscriptionWallet = 0;

    async function loadStoreSubscriptions(vendor) {
        if (!vendor || !vendor.id) {
            return;
        }

        storeSubscriptionVendor = vendor;
        storeSubscriptionCurrency = await getCurrencyForStore(vendor);

        var snapshots = await database.collection('vendor_subscription_plans')
            .where('vendorID', '==', vendor.id)
            .where('isEnable', '==', true)
            .get();

        if (snapshots.empty) {
            return;
        }

        var activeRegionId = await getActiveRegionId();
        var html = '';
        var shown = 0;
        storeSubscriptionPlans = {};

        await loadHeldStoreSubscription(vendor.id);
        await loadStoreSubscriptionWallet();

        snapshots.docs.forEach(function (doc) {
            var plan = doc.data();
            plan.id = plan.id || doc.id;

            if (!storePlanSoldHere(plan, activeRegionId)) {
                return;
            }

            storeSubscriptionPlans[plan.id] = plan;
            shown++;
            html += buildStorePlanCard(plan);
        });

        if (shown === 0) {
            return;
        }

        document.getElementById('store_subscription_plans').innerHTML = html;
        renderHeldStoreSubscription();
        $('#store_subscriptions').show();
    }

    /* A plan belongs to one store, and a store to one region, so the plan
     * carries a single regionId rather than a list. An empty one means the
     * store has no region set - show it rather than hide the store's own
     * offer, which matches how an unresolved region is treated elsewhere. */
    function storePlanSoldHere(plan, regionId) {
        if (!plan.regionId || !regionId) {
            return true;
        }

        return String(plan.regionId) === String(regionId);
    }

    async function loadStoreSubscriptionWallet() {
        storeSubscriptionWallet = await spideliPlanWallet();
    }

    async function loadHeldStoreSubscription(vendorID) {
        storeSubscriptionHeld = await spideliPlanSubscriptions('vendor_subscriptions', 'vendorID', vendorID);
    }

    function renderHeldStoreSubscription() {
        $('#store_subscription_current_list').html(spideliHeldPlansHtml(storeSubscriptionHeld));
        $('#store_subscription_current').toggle(storeSubscriptionHeld.list.length > 0);
    }

    function buildStorePlanCard(plan) {
        return spideliPlanCard({
            plan: plan, priceText: formatCurrency(parseFloat(plan.price || 0) || 0, storeSubscriptionCurrency),
            wallet: storeSubscriptionWallet, held: storeSubscriptionHeld, buyClass: 'store-subscribe-btn', topupClass: 'store-topup-btn'
        });
    }

    /* A NATIVE delegated listener, not $(document).on(...).
     *
     * This partial is included in the body, above the products, so its script
     * runs BEFORE the footer loads jQuery - $ does not exist yet at this
     * point. Everything else here only runs on click or from the page's ready
     * handler, by which time it does.
     */
    document.addEventListener('click', async function (event) {
        var button = (event.target && event.target.closest)
            ? event.target.closest('.store-subscribe-btn')
            : null;

        if (!button) {
            return;
        }

        var plan = storeSubscriptionPlans[button.getAttribute('data-id')];
        if (!plan) {
            return;
        }

        /* Checked again here because this is where the money moves. A disabled
         * button is a courtesy, not a guard. */
        if (storeSubscriptionHeld.list.length) {
            return;
        }

        var price = parseFloat(plan.price || 0) || 0;
        var message = "{{ trans('lang.subscription_confirm') }}"
            .replace(':plan', plan.title || '')
            .replace(':price', formatCurrency(price, storeSubscriptionCurrency));

        if (!window.confirm(message)) {
            return;
        }

        $('.store-subscribe-btn').prop('disabled', true);
        jQuery("#overlay").show();

        try {
            await purchaseStorePlanFromWallet(plan, storeSubscriptionVendor);
            showStoreSubscriptionStatus("{{ trans('lang.store_subscription_purchased') }}", false);
            await loadHeldStoreSubscription(plan.vendorID);
            await loadStoreSubscriptionWallet();
            redrawStorePlanCards();
        } catch (err) {
            showStoreSubscriptionStatus(spideliPlanRefusal(err), true);
            if (err && err.message === 'HELD') {   // bought in another tab: show it
                await loadHeldStoreSubscription(plan.vendorID);
                redrawStorePlanCards();
            }
            $('.store-subscribe-btn').prop('disabled', false);
        }

        jQuery("#overlay").hide();
    });

    /* Off to the top-up screen with the plan's price and the plan
     * remembered. Every gateway the region carries is offered there, and the
     * subscription completes on the way back.
     *
     * The money is never at risk in between: if anything goes wrong after the
     * payment, it is sitting in the customer's wallet and the plan can be
     * bought with one press. */
    document.addEventListener('click', function (event) {
        var button = (event.target && event.target.closest)
            ? event.target.closest('.store-topup-btn')
            : null;

        if (!button) {
            return;
        }

        var plan = storeSubscriptionPlans[button.getAttribute('data-id')];
        if (!plan) {
            return;
        }

        if (!storeSubscriptionHeld.list.length) {
            spideliPlanTopUp(plan, storeSubscriptionWallet);
        }
    });

    function redrawStorePlanCards() {
        var html = '';
        Object.keys(storeSubscriptionPlans).forEach(function (id) {
            html += buildStorePlanCard(storeSubscriptionPlans[id]);
        });
        document.getElementById('store_subscription_plans').innerHTML = html;
        renderHeldStoreSubscription();
    }

    function showStoreSubscriptionStatus(message, isError) {
        $('#store_subscription_status')
            .text(message)
            .removeClass('alert-success alert-danger')
            .addClass(isError ? 'alert-danger' : 'alert-success')
            .show();
    }
</script>
