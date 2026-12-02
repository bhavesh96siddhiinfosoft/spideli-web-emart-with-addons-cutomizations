{{-- F27: instead of reloading for ever - checks that the server answers before reloading, says when the connection is
     lost, and stops after 10 minutes. Needs $retryUrl and #wait_msg, .spin on the page. --}}
<script>
(function () {
    var URL_ = {!! json_encode($retryUrl) !!}, PING = {!! json_encode(asset('js/spideli-network.js')) !!};
    var T = {!! json_encode(['lost' => trans('lang.net_wait_lost'), 'long' => trans('lang.net_wait_long')]) !!};
    var KEY = 'spideliWait:' + URL_, LIMIT = window.SPIDELI_WAIT_LIMIT || 600000, STEP = window.SPIDELI_WAIT_STEP || 5000;
    var start = Date.now(), msg = document.getElementById('wait_msg'), spin = document.querySelector('.spin');
    try { start = parseInt(sessionStorage.getItem(KEY), 10) || start; sessionStorage.setItem(KEY, start); } catch (e) { }
    function show(text) { msg.textContent = text; msg.style.display = text ? 'block' : 'none'; spin.style.display = text ? 'none' : ''; }
    function lost() { show(T.lost); setTimeout(tick, STEP); }
    function go() { (window.SPIDELI_WAIT_GO || function (u) { window.location.href = u; })(URL_); }
    function tick() {
        if (Date.now() - start > LIMIT) {
            show(T.long);
            return;
        }
        if (navigator.onLine === false) { lost(); return; }
        var done = false, timer = setTimeout(function () { if (!done) { done = true; lost(); } }, 10000);
        fetch(PING + (PING.indexOf('?') < 0 ? '?' : '&') + 'p=' + Date.now(), {method: 'HEAD', cache: 'no-store'}).then(function (r) {
            if (done) { return; }
            done = true; clearTimeout(timer);
            if (r.ok) { show(''); go(); } else { lost(); }
        }, function () { if (!done) { done = true; clearTimeout(timer); lost(); } });
    }
    document.querySelectorAll('a[href]').forEach(function (a) {   // "Check now" starts the 10 minutes again
        a.addEventListener('click', function () { try { sessionStorage.removeItem(KEY); } catch (e) { } });
    });
    setTimeout(tick, STEP);
})();
</script>
