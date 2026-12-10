{{-- RE5 repairs: the photo upload of realestate._tk_photos (every block on the page), to real_estate/tickets/{uid}/. --}}
<script>
(function () {
    var T = {!! json_encode(['uploading' => trans('lang.re_tk_photo_uploading'), 'failed' => trans('lang.re_tk_photo_failed'), 'type' => trans('lang.re_tk_photo_type'),
        'size' => trans('lang.re_tk_photo_size'), 'wait' => trans('lang.re_tk_photo_wait'), 'remove' => trans('lang.re_tk_photo_remove'), 'full' => trans('lang.re_tk_err_photos_max')]) !!};
    var TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'};
    document.querySelectorAll('.re-tk-photos').forEach(function (box) {
        var max = parseInt(box.getAttribute('data-max'), 10) || 4, list = box.querySelector('.re-tk-list'), input = box.querySelector('.re-tk-file'),
            state = box.querySelector('.re-tk-state'), form = box.closest('form'), busy = 0;
        function count() { return list.querySelectorAll('.re-tk-photo').length; }
        function add(url) {
            var d = document.createElement('div'); d.className = 're-tk-photo'; d.style.position = 'relative';
            var img = document.createElement('img'); img.src = url; img.alt = ''; img.style.cssText = 'width:84px;height:64px;object-fit:cover;border-radius:8px';
            var h = document.createElement('input'); h.type = 'hidden'; h.name = 'photos[]'; h.value = url;
            var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm btn-danger re-tk-rm'; b.style.cssText = 'position:absolute;top:2px;right:2px;padding:0 6px;line-height:1.4';
            b.setAttribute('aria-label', T.remove); b.innerHTML = '&times;';
            d.appendChild(img); d.appendChild(h); d.appendChild(b); list.appendChild(d);
        }
        list.addEventListener('click', function (e) { var b = e.target.closest('.re-tk-rm'); if (b) { b.parentNode.remove(); state.textContent = ''; } });
        input.addEventListener('change', async function () {
            var files = Array.prototype.slice.call(input.files || []); input.value = ''; state.className = 'small mt-1 re-tk-state'; state.textContent = '';
            var uid = (typeof cuser_id !== 'undefined' && cuser_id) ? cuser_id : (((window.firebase && firebase.auth().currentUser) || {}).uid || 'guest');
            for (var i = 0; i < files.length; i++) {
                var f = files[i];
                if (count() >= max) { state.className = 'small mt-1 re-tk-state text-danger'; state.textContent = T.full.replace(':n', max); break; }
                if (!TYPES[f.type]) { state.className = 'small mt-1 re-tk-state text-danger'; state.textContent = T.type; continue; }
                if (f.size > 8 * 1024 * 1024) { state.className = 'small mt-1 re-tk-state text-danger'; state.textContent = T.size; continue; }
                busy++; state.className = 'small mt-1 re-tk-state text-muted'; state.textContent = T.uploading;
                try {
                    var path = 'real_estate/tickets/' + uid + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 10) + '.' + TYPES[f.type];
                    var snap = await firebase.storage().ref(path).put(f, { contentType: f.type });
                    add(await snap.ref.getDownloadURL()); state.textContent = '';
                } catch (err) {
                    state.className = 'small mt-1 re-tk-state text-danger'; state.textContent = T.failed;
                }
                busy--;
            }
        });
        if (form) { form.addEventListener('submit', function (e) { if (busy > 0) { e.preventDefault(); state.className = 'small mt-1 re-tk-state text-danger'; state.textContent = T.wait; } }); }
    });
})();
</script>
