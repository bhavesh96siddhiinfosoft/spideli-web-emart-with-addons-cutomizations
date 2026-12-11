@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool profile (user, 11 Dec: as the Poolmate web profile, only what Spideli needs, only in the Carpool section): Verification
     (the carpool documents the admin defined, front / back photos to Firebase Storage, then "Submit for verification": the admin
     approves them), My vehicles (add, edit, delete), Preferences (bio, gender, travel preferences). CarpoolProfile. --}}
@php
    use App\Services\CarpoolShop;
    use App\Services\CarpoolProfile;
    [$makes, $models] = $catalogue;
    $prefs = (array)old('preferences', is_array($user['carpoolPreferences'] ?? null) ? $user['carpoolPreferences'] : []);
    $docBadge = ['none' => ['secondary', 'cp_docs_st_none'], 'uploaded' => ['warning', 'cp_docs_st_uploaded'], 'approved' => ['success', 'cp_docs_st_approved'], 'rejected' => ['danger', 'cp_docs_st_rejected']];
    $stateCls = ['approved' => 'success', 'pending' => 'warning', 'none' => 'secondary'];
    $editId = (string)request()->query('edit', old('editId', ''));
    $edit = $editId !== '' && isset($vehicles[$editId]) ? $vehicles[$editId] : null;
    $v = function ($k, $d = '') use ($edit) { return old($k, $edit[$k] ?? $d); };
@endphp
<style>
    .cpp-bar { background: #f6f7fb; border-bottom: 1px solid #eef0f3; }
    .cpp-tabs { display: flex; border-bottom: 1px solid #e9ecf5; margin-bottom: 24px; flex-wrap: wrap; }
    .cpp-tab { padding: 14px 22px; font-size: 15px; font-weight: 500; letter-spacing: .04em; text-transform: uppercase; color: #596780; position: relative; }
    .cpp-tab:hover { color: var(--ev-accent); text-decoration: none; }
    .cpp-tab.active { color: var(--ev-accent); }
    .cpp-tab.active:after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ev-accent); }
    .cpp-card { background: #fff; border: 1px solid #e9ecf5; border-radius: 14px; padding: 20px; margin-bottom: 16px; }
    .cpp-side { border: 1px dashed #c3d4e9; border-radius: 10px; padding: 12px; text-align: center; background: #fafbfe; height: 100%; }
    .cpp-side img { max-width: 100%; max-height: 140px; border-radius: 8px; object-fit: contain; }
    .cpp-plain { display: block; width: 100%; height: 48px; padding: 10px 12px; border: 1px solid #c3d4e9; border-radius: 6px; background: #fff; }
    .cpp-btn { background: var(--ev-accent); color: #fff; border: 0; border-radius: 6px; padding: 11px 24px; font-weight: 600; }
    .cpp-btn:hover { opacity: .9; color: #fff; }
    .cpp-car { display: flex; align-items: center; gap: 14px; border: 1px solid #e9ecf5; border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; background: #fff; }
</style>
<div class="cpp-bar mb-4">
    <div class="container py-3 d-flex align-items-center justify-content-between flex-wrap" style="gap:10px;max-width:1000px">
        <h3 class="mb-0">{{ trans('lang.cp_profile') }}</h3>
        <span class="badge badge-{{ $stateCls[$state] }} px-3 py-2" id="cpp_state">{{ trans('lang.cp_prof_state_' . $state) }}</span>
    </div>
</div>
<div class="siddhi-popular">
    <div class="container pb-5" style="max-width:1000px">
        @if ($ok)<div class="alert alert-success" id="cpp_ok">{{ $ok }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cpp_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        <div class="cpp-tabs" role="tablist">
            @foreach (['docs' => 'cp_prof_tab_docs', 'vehicles' => 'cp_prof_tab_vehicles', 'prefs' => 'cp_prof_tab_prefs'] as $k => $label)
                <a href="{{ route('carpool.profile', ['tab' => $k]) }}" class="cpp-tab {{ $tab === $k ? 'active' : '' }}" id="cpp_tab_{{ $k }}" role="tab">{{ trans('lang.' . $label) }}</a>
            @endforeach
        </div>

        @if ($tab === 'docs')
            {{-- Verification (Poolmate's "Identity verification") --}}
            <p class="text-muted" id="cpp_docs_help">{{ $needsDocs ? trans('lang.cp_docs_help_needed') : trans('lang.cp_docs_help_optional') }}</p>
            @if (!$types)
                <div class="alert alert-info" id="cpp_docs_none">{{ trans('lang.cp_docs_none_defined') }}</div>
            @else
                <form method="POST" action="{{ route('carpool.profile.documents') }}" id="cppDocsForm">
                    @csrf
                    @foreach ($types as $did => $t)
                        @php $sent = $mine[$did] ?? null; $st = $sent['status'] ?? 'none'; $locked = $st === 'approved'; @endphp
                        <div class="cpp-card cpp-doc" id="doc_{{ $did }}">
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap:8px">
                                <strong>{{ $t['title'] }}</strong>
                                <span class="badge badge-{{ $docBadge[$st][0] }} px-3 py-2">{{ trans('lang.' . $docBadge[$st][1]) }}</span>
                            </div>
                            @if ($st === 'rejected')<p class="small text-danger mb-2">{{ trans('lang.cp_docs_rejected_help') }}</p>@endif
                            <div class="row">
                                @foreach (['front' => 'frontImage', 'back' => 'backImage'] as $side => $field)
                                    @if ($t[$side . 'Side'])
                                        @php $cur = $st !== 'rejected' && CarpoolProfile::ownFile($sent[$field] ?? '', $uid) ? $sent[$field] : ''; @endphp
                                        <div class="col-md-6 mb-2">
                                            <div class="cpp-side cpp-upload" data-doc="{{ $did }}" data-side="{{ $side }}">
                                                <div class="small font-weight-bold mb-2">{{ trans('lang.cp_docs_' . $side) }}</div>
                                                <div class="cpp-preview mb-2">@if ($cur !== '')<a href="{{ $cur }}" target="_blank" rel="noopener"><img src="{{ $cur }}" alt=""></a>@endif</div>
                                                <input type="hidden" name="{{ $side }}[{{ $did }}]" class="cpp-url" value="">
                                                @if (!$locked)
                                                    <input type="file" class="form-control-file cpp-file" accept="image/jpeg,image/png,image/webp" aria-label="{{ $t['title'] }} - {{ trans('lang.cp_docs_' . $side) }}">
                                                    <div class="small mt-1 cpp-up-state text-muted">{{ $cur !== '' ? trans('lang.cp_docs_replace') : '' }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <button type="submit" class="cpp-btn" id="cpp_docs_submit">{{ trans('lang.cp_docs_submit') }}</button>
                    <p class="small text-muted mt-2">{{ trans('lang.cp_docs_after') }}</p>
                </form>
            @endif

        @elseif ($tab === 'vehicles')
            {{-- My vehicles (Poolmate's vehicles tab): add, edit, delete --}}
            <div id="cpp_cars">
                @forelse ($vehicles as $vid => $car)
                    <div class="cpp-car" id="car_{{ $vid }}">
                        <i class="fa fa-car" style="font-size:26px;color:var(--ev-accent)"></i>
                        <div class="flex-grow-1"><strong>{{ trim(($car['makeName'] ?? '') . ' ' . ($car['modelName'] ?? '')) }}</strong>
                            <div class="small text-muted">{{ implode(' · ', array_filter([(string)($car['plateNumber'] ?? ''), (string)($car['color'] ?? ''), (string)($car['year'] ?? ''),
                                !empty($car['seats']) ? trans('lang.cp_veh_seats_n', ['n' => (int)$car['seats']]) : '', (string)($vtypes[$car['vehicleTypeId'] ?? '']['name'] ?? '')], 'strlen')) }}</div></div>
                        <a href="{{ route('carpool.profile', ['tab' => 'vehicles', 'edit' => $vid]) }}#cppCarForm" class="btn btn-sm btn-outline-primary">{{ trans('lang.cp_edit') }}</a>
                        <form method="POST" action="{{ route('carpool.profile.vehicle.delete', $vid) }}" onsubmit="return confirm({{ json_encode(trans('lang.cp_veh_delete_confirm')) }})">@csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ trans('lang.cp_delete') }}</button></form>
                    </div>
                @empty
                    <p class="text-muted" id="cpp_no_cars">{{ trans('lang.cp_no_vehicle_yet') }}</p>
                @endforelse
            </div>
            <form method="POST" action="{{ $edit ? route('carpool.profile.vehicle', $editId) : route('carpool.profile.vehicle') }}" class="cpp-card mt-3" id="cppCarForm">
                @csrf
                @if ($edit)<input type="hidden" name="editId" value="{{ $editId }}">@endif
                <h5 class="mb-3">{{ $edit ? trans('lang.cp_veh_edit') : trans('lang.cp_add_vehicle') }}</h5>
                <div class="form-row">
                    @if ($vtypes)
                        <div class="col-md-4 mb-3"><label for="cpp_vtype">{{ trans('lang.cp_veh_type') }}</label><select class="cpp-plain" id="cpp_vtype" name="vehicleTypeId"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($vtypes as $tid => $vt)<option value="{{ $tid }}" {{ $v('vehicleTypeId') === $tid ? 'selected' : '' }}>{{ $vt['name'] ?? '' }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-4 mb-3"><label for="cpp_make">{{ trans('lang.cp_veh_make') }}</label><select class="cpp-plain" id="cpp_make" name="makeId" data-model="{{ $v('modelId') }}"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($makes as $mid => $mn)<option value="{{ $mid }}" {{ $v('makeId') === $mid ? 'selected' : '' }}>{{ $mn }}</option>@endforeach</select></div>
                    <div class="col-md-4 mb-3"><label for="cpp_model">{{ trans('lang.cp_veh_model') }}</label><select class="cpp-plain" id="cpp_model" name="modelId"><option value="">{{ trans('lang.cp_choose') }}</option></select></div>
                    <div class="col-md-4 mb-3"><label for="cpp_plate">{{ trans('lang.cp_veh_plate') }}</label><input type="text" class="cpp-plain" id="cpp_plate" name="plateNumber" maxlength="20" value="{{ $v('plateNumber') }}"></div>
                    <div class="col-md-4 mb-3"><label for="cpp_color">{{ trans('lang.cp_veh_color') }}</label><input type="text" class="cpp-plain" id="cpp_color" name="color" maxlength="30" value="{{ $v('color') }}"></div>
                    <div class="col-md-2 col-6 mb-3"><label for="cpp_year">{{ trans('lang.cp_veh_year') }}</label><input type="number" class="cpp-plain" id="cpp_year" name="year" min="1980" max="{{ (int)gmdate('Y') + 1 }}" value="{{ $v('year') }}"></div>
                    <div class="col-md-2 col-6 mb-3"><label for="cpp_seats">{{ trans('lang.cp_veh_seats') }}</label><select class="cpp-plain" id="cpp_seats" name="seats">@for ($s = 2; $s <= 9; $s++)<option value="{{ $s }}" {{ (int)$v('seats', 5) === $s ? 'selected' : '' }}>{{ $s }}</option>@endfor</select></div>
                    @if (!$region && $regionChoices)
                        <div class="col-md-4 mb-3"><label for="cpp_region">{{ trans('lang.cp_region') }}</label><select class="cpp-plain" id="cpp_region" name="regionId"><option value="">{{ trans('lang.cp_choose_region') }}</option>@foreach ($regionChoices as $rid => $rn)<option value="{{ $rid }}" {{ $v('regionId') === $rid ? 'selected' : '' }}>{{ $rn }}</option>@endforeach</select></div>
                    @endif
                </div>
                <p class="small text-muted">{{ trans('lang.cp_veh_seats_help') }}</p>
                <button type="submit" class="cpp-btn" id="cpp_car_save">{{ trans('lang.cp_veh_save') }}</button>
                @if ($edit)<a href="{{ route('carpool.profile', ['tab' => 'vehicles']) }}" class="btn btn-link">{{ trans('lang.cp_cancel') }}</a>@endif
            </form>

        @else
            {{-- Preferences (Poolmate's travel preferences, its bio; the gender for "women only") --}}
            <form method="POST" action="{{ route('carpool.profile.save') }}" class="cpp-card" id="cppPrefsForm">
                @csrf
                <div class="form-row">
                    <div class="col-md-4 mb-3"><label for="cpp_gender">{{ trans('lang.cp_prof_gender') }}</label>
                        <select class="cpp-plain" id="cpp_gender" name="gender"><option value="">-</option>@foreach (CarpoolProfile::GENDERS as $g)<option value="{{ $g }}" {{ old('gender', $user['gender'] ?? '') === $g ? 'selected' : '' }}>{{ trans('lang.cp_gender_' . strtolower($g)) }}</option>@endforeach</select>
                        <div class="small text-muted mt-1">{{ trans('lang.cp_prof_gender_help') }}</div></div>
                    @foreach (CarpoolShop::PREFERENCES as $topic => $codes)
                        <div class="col-md-4 mb-3"><label for="cpp_pref_{{ $topic }}">{{ trans('lang.cp_pref_title_' . $topic) }}</label>
                            <select class="cpp-plain" id="cpp_pref_{{ $topic }}" name="preferences[{{ $topic }}]"><option value="">-</option>@foreach ($codes as $c)<option value="{{ $c }}" {{ ($prefs[$topic] ?? '') === $c ? 'selected' : '' }}>{{ trans('lang.cp_pref_' . $topic . '_' . $c) }}</option>@endforeach</select></div>
                    @endforeach
                </div>
                <label for="cpp_bio">{{ trans('lang.cp_prof_bio') }}</label>
                <textarea class="form-control mb-3" id="cpp_bio" name="bio" rows="4" maxlength="500" placeholder="{{ trans('lang.cp_prof_bio_ph') }}">{{ old('bio', $user['carpoolBio'] ?? '') }}</textarea>
                <button type="submit" class="cpp-btn" id="cpp_prefs_save">{{ trans('lang.cp_prof_save') }}</button>
            </form>
        @endif
        <a href="{{ url('/') . '?pane=publish#cp_card' }}" class="btn btn-link px-0 mt-2" id="cpp_back"><i class="fa fa-arrow-left mr-1"></i> {{ trans('lang.cp_prof_back') }}</a>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script>
(function () {
    /* the car's model list follows the make (Car Make / Car Model catalogue) */
    var MODELS = {!! json_encode($models) !!}, make = document.getElementById('cpp_make'), model = document.getElementById('cpp_model');
    function fill() {
        if (!make || !model) { return; }
        var want = make.getAttribute('data-model') || model.value; model.length = 1;
        Object.keys(MODELS).forEach(function (id) { if (MODELS[id].makeId === make.value) { var o = document.createElement('option'); o.value = id; o.textContent = MODELS[id].name; if (id === want) { o.selected = true; } model.appendChild(o); } });
        make.setAttribute('data-model', '');
    }
    if (make) { make.addEventListener('change', fill); fill(); }

    /* the documents' photos: uploaded to Storage carpool_documents/{uid}/ (as the Poolmate web), the link kept for "Submit" */
    var UID = {!! json_encode($uid) !!}, T = {!! json_encode(['uploading' => trans('lang.cp_docs_uploading'), 'failed' => trans('lang.cp_docs_upload_failed'), 'type' => trans('lang.cp_docs_type'),
        'size' => trans('lang.cp_docs_size'), 'ready' => trans('lang.cp_docs_ready'), 'wait' => trans('lang.cp_docs_wait')]) !!};
    var TYPES = {'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp'}, busy = 0, form = document.getElementById('cppDocsForm');
    document.querySelectorAll('.cpp-upload').forEach(function (box) {
        var input = box.querySelector('.cpp-file'), state = box.querySelector('.cpp-up-state'), url = box.querySelector('.cpp-url'), prev = box.querySelector('.cpp-preview');
        if (!input) { return; }
        input.addEventListener('change', async function () {
            var f = input.files && input.files[0]; input.value = '';
            if (!f) { return; }
            if (!TYPES[f.type]) { state.className = 'small mt-1 cpp-up-state text-danger'; state.textContent = T.type; return; }
            if (f.size > 8 * 1024 * 1024) { state.className = 'small mt-1 cpp-up-state text-danger'; state.textContent = T.size; return; }
            busy++; state.className = 'small mt-1 cpp-up-state text-muted'; state.textContent = T.uploading;
            try {
                var path = 'carpool_documents/' + UID + '/' + box.getAttribute('data-doc') + '_' + box.getAttribute('data-side') + '_' + Date.now() + '.' + TYPES[f.type];
                var snap = await firebase.storage().ref(path).put(f, { contentType: f.type });
                var link = await snap.ref.getDownloadURL();
                url.value = link; prev.innerHTML = ''; var img = document.createElement('img'); img.src = link; img.alt = ''; prev.appendChild(img);
                state.className = 'small mt-1 cpp-up-state text-success'; state.textContent = T.ready;
            } catch (err) {
                state.className = 'small mt-1 cpp-up-state text-danger'; state.textContent = T.failed;
            }
            busy--;
        });
    });
    if (form) { form.addEventListener('submit', function (e) { if (busy > 0) { e.preventDefault(); alert(T.wait); } }); }
})();
</script>
