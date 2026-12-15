{{--
    F66 (client, 15 Dec 2026): a downloadable receipt for an on-demand booking, with its tasks (point 88). Included by
    the accepted / ongoing / completed booking pages after layouts.footer and the tasks script. It reuses the site's PDF
    receipt (partials.order_receipt: the service, the summary, the payment, Spideli's signature) and adds the Tasks
    table. Every figure is taken from what the page already shows, so the PDF and the screen never disagree.
--}}
@include('partials.order_receipt')
<script type="text/javascript">
    var bookingReceiptText = {
        receipt: {!! json_encode(trans('lang.receipt_title')) !!},
        summary: {!! json_encode(trans('lang.receipt_summary_title')) !!},
        subtotal: {!! json_encode(trans('lang.booking_subtotal')) !!},
        discount: {!! json_encode(trans('lang.order_discount')) !!},
        platform: {!! json_encode(trans('lang.platform_charge')) !!},
        tax: {!! json_encode(trans('lang.order_total_tax')) !!},
        coupon: {!! json_encode(trans('lang.used_coupon')) !!},
        extra: {!! json_encode(trans('lang.extra_charges')) !!},
        tasks: {!! json_encode(trans('lang.f66_tasks')) !!},
        date: {!! json_encode(trans('lang.date')) !!},
        task: {!! json_encode(trans('lang.f66_task')) !!},
        worker: {!! json_encode(trans('lang.f66_worker')) !!},
        status: {!! json_encode(trans('lang.status')) !!},
        price: {!! json_encode(trans('lang.price')) !!},
        payment: {!! json_encode(trans('lang.f66_payment')) !!},
        pending: {!! json_encode(trans('lang.task_status_pending')) !!},
        inProgress: {!! json_encode(trans('lang.task_status_in_progress')) !!},
        done: {!! json_encode(trans('lang.task_status_done')) !!},
        paid: {!! json_encode(trans('lang.task_paid')) !!},
        unpaid: {!! json_encode(trans('lang.task_unpaid')) !!},
        noWorker: {!! json_encode(trans('lang.f66_no_worker')) !!},
        tasksTotal: {!! json_encode(trans('lang.f66_tasks_total')) !!},
        tasksPaid: {!! json_encode(trans('lang.f66_tasks_paid')) !!},
        tasksDue: {!! json_encode(trans('lang.f66_tasks_due')) !!},
        progress: {!! json_encode(trans('lang.f66_progress')) !!}
    };

    function bookingReceiptPlain(sel) {
        var el = $(sel).first();
        return el.length ? $.trim(el.text()).replace(/\s+/g, ' ') : '';
    }

    /* The Tasks part ({title, head, rows, lines}) from the tasks the page shows (customerTasks, my_booking tasks
     * script); null when the booking has none. */
    function bookingReceiptTasks(tasks, workers, money) {
        if (!tasks || !tasks.length) { return null; }
        var T = bookingReceiptText, total = 0, paid = 0, done = 0;
        var rows = tasks.map(function (t) {
            var price = parseFloat(t.price) || 0;
            total += price;
            if (t.paid === true) { paid += price; }
            if (t.status === 'done') { done++; }
            var date = (t.date && typeof t.date.toDate === 'function') ? t.date.toDate().toLocaleDateString() : '';
            var status = t.status === 'done' ? T.done : (t.status === 'in_progress' ? T.inProgress : T.pending);
            var worker = t.workerId ? ((workers && workers[t.workerId]) || '') : T.noWorker;
            var title = String(t.title || '') + (t.description ? '\n' + String(t.description) : '');
            return [date, title, worker, status, money(price), t.paid === true ? T.paid : T.unpaid];
        });
        return {
            title: T.tasks + ' (' + T.progress.replace(':done', done).replace(':count', tasks.length) + ')',
            head: [T.date, T.task, T.worker, T.status, T.price, T.payment],
            rows: rows,
            lines: [
                { label: T.tasksTotal, value: money(total) },
                { label: T.tasksPaid, value: money(paid) },
                { label: T.tasksDue, value: money(Math.max(0, total - paid)), bold: true }
            ]
        };
    }

    /* The whole receipt, read from the page when the button is pressed. */
    function buildBookingReceipt() {
        var T = bookingReceiptText, plain = bookingReceiptPlain;
        var items = [];
        $('#order-items tr').each(function () {
            var name = $(this).find('td.prod-name');
            if (!name.length) { return; }
            items.push({
                name: $.trim(name.text()),
                quantity: $.trim($(this).find('td.qunt').text()).replace(/^x\s*/, ''),
                price: $.trim($(this).find('td.product_price').text()),
                total: $.trim($(this).find('td.total_product_price').text())
            });
        });
        var lines = [];
        var add = function (label, value) { if (value) { lines.push({ label: label, value: value }); } };
        add(T.subtotal, plain('#order-subtotal'));
        var discount = plain('#order-discount');
        if (discount && !/^-?\D*0+([.,]0+)?\D*$/.test(discount)) { add(T.discount, discount); }
        add(T.platform, plain('#platform-fee'));
        if ($('.order_tax_div').is(':visible')) { add(T.tax, plain('#total_tax_amount')); }
        if ($('.used_coupon_code_div').is(':visible')) { add(T.coupon, plain('#used_coupon_code')); }
        $('#extra_charges .extra-charge-row').each(function () {
            var spans = $(this).children('span');
            if (spans.length >= 2) {
                var label = $.trim(spans.first().clone().children('small').remove().end().text());
                add(T.extra + ': ' + label, $.trim(spans.last().text()).replace(/\s+/g, ' '));
            }
        });
        var status = plain('#booking-status');
        var completed = /complete/i.test(status) || $('#review_btn').length > 0;
        var money = (typeof customerTaskMoney === 'function') ? customerTaskMoney : function (a) { return String(a); };
        var tasks = (typeof customerTasks !== 'undefined' && customerTasks) ? bookingReceiptTasks(customerTasks.tasks, customerTasks.workers, money) : null;
        return {
            title: completed ? T.receipt : T.summary,
            orderNumber: plain('#booking-id') || (typeof orderId !== 'undefined' ? orderId : ''),
            date: plain('#booking-date'),
            status: status,
            storeName: plain('.provider-title'),
            storeAddress: '',
            billingName: plain('#billing_name'),
            billingAddress: [plain('#billing_line1'), plain('#billing_line2'), plain('#billing_country')].filter(function (v) { return v; }).join(', '),
            items: items,
            lines: lines,
            total: plain('#order-total'),
            paymentStatus: plain('#payment-status'),
            tasks: tasks
        };
    }

    /* The button (data-receipt-id) asks order_receipt for this; shown once the booking's total is on the page. */
    window.resolveOrderReceipt = function () { return buildBookingReceipt(); };
    (function waitForBooking(n) {
        if (bookingReceiptPlain('#order-total')) { $('.download-receipt-btn').show(); return; }
        if (n < 120) { setTimeout(function () { waitForBooking(n + 1); }, 500); }
    })(0);
</script>
