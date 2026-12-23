{{-- #114: the subscription plans a provider sells (provider_subscription_plans, enabled), each with Subscribe -> the purchase page
     (/provider-subscription/{planId}, server). On the provider's page and, since 23 Dec (user), on the page of their services.
     Hidden when there are none. The page calls spideliProviderPlans(providerId) once the layout's footer is loaded. --}}
<div id="provider-plans" class="mb-4" style="display:none;">
    <h5 class="font-weight-bold mb-1">{{ trans('lang.provider_sub_plans_heading') }}</h5>
    <p class="text-muted small mb-3">{{ trans('lang.provider_sub_plans_intro') }}</p>
    <div id="provider-plans-list" class="row"></div>
</div>
<script type="text/javascript">
    /* Text from Firestore is always escaped. */
    function spdPlanEsc(value) {
        return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* The price as the purchase page charges it: in the currency of the plan's region, whatever the visitor's region is. */
    function spdPlanPrice(plan, currency) {
        var amount = (parseFloat(plan.price) || 0).toFixed(parseInt((currency || {}).decimal_degits, 10) || 0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        var symbol = (currency || {}).symbol || '';
        return (currency || {}).symbolAtRight ? amount + ' ' + symbol : symbol + amount;
    }

    function buildProviderPlanCard(plan, currency) {
        var period = String(plan.expiryDay) === '365' ? @json(trans('lang.provider_sub_per_year')) : @json(trans('lang.provider_sub_per_month'));
        var points = (Array.isArray(plan.plan_points) ? plan.plan_points : []).filter(function (p) { return String(p || '').trim() !== ''; });
        var html = '<div class="col-lg-4 col-md-6 mb-3"><div class="border rounded p-3 h-100 d-flex flex-column">';
        html += '<h6 class="font-weight-bold mb-1">' + spdPlanEsc(plan.title) + '</h6>';
        html += '<div class="mb-2"><span class="h5 font-weight-bold">' + spdPlanEsc(spdPlanPrice(plan, currency)) + '</span> <span class="text-muted small">' + spdPlanEsc(period) + '</span></div>';
        if (plan.description) {
            html += '<p class="small text-muted mb-2" style="white-space:pre-wrap">' + spdPlanEsc(plan.description) + '</p>';
        }
        if (points.length) {
            html += '<ul class="small pl-3 mb-2">' + points.map(function (p) { return '<li>' + spdPlanEsc(p) + '</li>'; }).join('') + '</ul>';
        }
        var url = "{{ route('provider-subscription.show', 'PLANID00') }}".replace('PLANID00', encodeURIComponent(plan.id));
        html += '<a class="btn btn-primary btn-sm mt-auto" href="' + url + '">' + spdPlanEsc(@json(trans('lang.provider_sub_subscribe'))) + '</a>';
        return html + '</div></div>';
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
        var cards = await Promise.all(plans.map(async function (plan) {
            var currency = await recordCurrencyRef(plan.regionId).get();
            return buildProviderPlanCard(plan, currency.docs.length ? currency.docs[0].data() : null);
        }));
        $('#provider-plans-list').html(cards.join(''));
        $('#provider-plans').show();
    }
</script>
