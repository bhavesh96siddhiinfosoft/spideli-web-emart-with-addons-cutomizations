{{-- Carpool: Poolmate web's upload boxes (a dashed area "click to upload", a hint, then the previews with a remove button),
     for the carpool documents and the car photos. Each .cpu-box: data-folder (Storage folder, under the customer's uid),
     data-name (the hidden input's name: "photos[]" for several, "front[DL]" for one), data-max, data-prefix (file name start).
     Existing files: .cpu-preview items rendered by the page. Needs $uid. --}}
<style>
    .cpu-box .cpu-drop { position: relative; border: 2px dashed #d4d9e3; border-radius: 12px; padding: 22px 12px; text-align: center; color: #6b7280; transition: border-color .15s; background: #fff; }
    .cpu-box .cpu-drop:hover { border-color: var(--ev-accent); }
    .cpu-box .cpu-drop input[type=file] { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .cpu-box .cpu-drop i { font-size: 26px; color: #9ca3af; display: block; margin-bottom: 6px; }
    .cpu-box .cpu-hint { display: block; font-size: 12px; color: #9ca3af; margin-top: 4px; }
    .cpu-box .cpu-previews { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 10px; }
    .cpu-box .cpu-preview { position: relative; width: 120px; height: 90px; border-radius: 10px; overflow: hidden; border: 1px solid #e5e7eb; background: #f9fafb; }
    .cpu-box .cpu-preview img { width: 100%; height: 100%; object-fit: cover; }
    .cpu-box .cpu-rm { position: absolute; top: 4px; right: 4px; width: 24px; height: 24px; border-radius: 50%; border: 0; background: rgba(0,0,0,.65); color: #fff; line-height: 24px; padding: 0; font-size: 14px; }
    .cpu-box .cpu-state { font-size: 13px; margin-top: 6px; }
    .cpu-box.cpu-locked .cpu-drop { display: none; }
</style>
<script>
(function () {
    var UID = {!! json_encode($uid) !!}, T = {!! json_encode(['uploading' => trans('lang.cp_docs_uploading'), 'failed' => trans('lang.cp_docs_upload_failed'), 'type' => trans('lang.cp_docs_type'),
        'size' => trans('lang.cp_docs_size'), 'ready' => trans('lang.cp_docs_ready'), 'wait' => trans('lang.cp_docs_wait'), 'full' => trans('lang.cp_veh_err_photos_max', ['n' => ':n']), 'remove' => trans('lang.cp_remove')]) !!};
    var TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'}, busy = 0;
    function preview(box, url) {
        var list = box.querySelector('.cpu-previews'), d = document.createElement('div'); d.className = 'cpu-preview';
        var img = document.createElement('img'); img.src = url; img.alt = '';
        var h = document.createElement('input'); h.type = 'hidden'; h.name = box.getAttribute('data-name'); h.value = url;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'cpu-rm'; b.setAttribute('aria-label', T.remove); b.innerHTML = '&times;';
        d.appendChild(img); d.appendChild(h); d.appendChild(b); list.appendChild(d);
    }
    function wire(box) {
        if (box.getAttribute('data-wired')) { return; }
        box.setAttribute('data-wired', '1');
        var input = box.querySelector('input[type=file]'), state = box.querySelector('.cpu-state'), max = parseInt(box.getAttribute('data-max'), 10) || 1;
        box.addEventListener('click', function (e) { var b = e.target.closest('.cpu-rm'); if (b) { b.parentNode.remove(); state.textContent = ''; } });
        if (!input) { return; }
        input.addEventListener('change', async function () {
            var files = Array.prototype.slice.call(input.files || []); input.value = ''; state.className = 'cpu-state'; state.textContent = '';
            for (var i = 0; i < files.length; i++) {
                var f = files[i], count = box.querySelectorAll('.cpu-preview').length;
                if (max === 1 && count >= 1) { box.querySelectorAll('.cpu-preview').forEach(function (p) { p.remove(); }); }
                else if (count >= max) { state.className = 'cpu-state text-danger'; state.textContent = T.full.replace(':n', max); break; }
                if (!TYPES[f.type]) { state.className = 'cpu-state text-danger'; state.textContent = T.type; continue; }
                if (f.size > 8 * 1024 * 1024) { state.className = 'cpu-state text-danger'; state.textContent = T.size; continue; }
                busy++; state.className = 'cpu-state text-muted'; state.textContent = T.uploading;
                try {
                    var path = box.getAttribute('data-folder') + '/' + UID + '/' + (box.getAttribute('data-prefix') || 'f') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8) + '.' + TYPES[f.type];
                    var snap = await firebase.storage().ref(path).put(f, { contentType: f.type });
                    preview(box, await snap.ref.getDownloadURL()); state.className = 'cpu-state text-success'; state.textContent = T.ready;
                } catch (err) { state.className = 'cpu-state text-danger'; state.textContent = T.failed; }
                busy--;
            }
        });
    }
    window.cpUploadsWire = function (root) { (root || document).querySelectorAll('.cpu-box').forEach(wire); };
    window.cpUploadsBusy = function () { return busy > 0; };
    window.cpUploadsWire();
    document.querySelectorAll('form').forEach(function (form) {
        if (!form.querySelector('.cpu-box')) { return; }
        form.addEventListener('submit', function (e) { if (busy > 0) { e.preventDefault(); alert(T.wait); } });
    });
})();
</script>
