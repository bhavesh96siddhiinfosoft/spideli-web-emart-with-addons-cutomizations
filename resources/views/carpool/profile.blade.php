@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Carpool profile (user, 11 Dec: as the Poolmate web profile, only what Spideli needs, only in the Carpool section; D29 Poolmate's
     look): Verification (the carpool documents the admin defined, Poolmate's upload boxes for the front / back photos, then
     "Submit for verification": the admin approves them), My vehicles (Poolmate's car cards with the photo and specs; add, edit,
     delete; the car's photos), Preferences (gender, travel preferences, bio). CarpoolProfile; the uploads: carpool._uploads. --}}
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
    $showForm = $edit || old('plateNumber') !== null || !$vehicles;
    $carPhotos = array_values(array_filter((array)old('photos', $edit['photos'] ?? []), function ($u) use ($uid) { return CarpoolProfile::ownPhoto($u, $uid) || (is_string($u) && preg_match('#^https://#', $u)); }));
@endphp
<style>
    .cpp-bar { background: #f6f7fb; border-bottom: 1px solid #eef0f3; }
    .cpp-tabs { display: flex; border-bottom: 1px solid #e9ecf5; margin-bottom: 24px; flex-wrap: wrap; }
    .cpp-tab { padding: 14px 22px; font-size: 15px; font-weight: 500; letter-spacing: .04em; text-transform: uppercase; color: #596780; position: relative; }
    .cpp-tab:hover { color: var(--ev-accent); text-decoration: none; }
    .cpp-tab.active { color: var(--ev-accent); }
    .cpp-tab.active:after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ev-accent); }
    .cpp-title { font-size: 20px; font-weight: 600; margin: 0 0 16px; color: #14142b; }
    .cpp-divider { border-top: 1px solid #eef0f3; margin: 28px 0; }
    .cpp-card { background: #fff; border: 1px solid #e9ecf5; border-radius: 14px; padding: 20px; margin-bottom: 16px; }
    .cpp-plain { display: block; width: 100%; height: 48px; padding: 10px 12px; border: 1px solid #c3d4e9; border-radius: 6px; background: #fff; }
    .cpp-btn { background: var(--ev-accent); color: #fff; border: 0; border-radius: 6px; padding: 11px 24px; font-weight: 600; display: inline-block; }
    .cpp-btn:hover { opacity: .9; color: #fff; text-decoration: none; }
    /* Poolmate web's vehicle cards */
    .cpp-vlist { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 18px; margin-bottom: 20px; }
    .cpp-vcard { background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 3px rgba(16,24,40,.08); border: 1px solid #eef0f3; transition: box-shadow .15s; }
    .cpp-vcard:hover { box-shadow: 0 6px 16px rgba(16,24,40,.12); }
    .cpp-vimg { height: 150px; overflow: hidden; background: #f3f4f6; display: flex; align-items: center; justify-content: center; }
    .cpp-vimg img { width: 100%; height: 100%; object-fit: cover; transition: transform .25s; }
    .cpp-vcard:hover .cpp-vimg img { transform: scale(1.05); }
    .cpp-vimg i { font-size: 46px; color: #c7cbd4; }
    .cpp-vdetails { padding: 14px 16px 6px; }
    .cpp-vtitle { font-size: 17px; font-weight: 600; margin-bottom: 8px; color: #14142b; }
    .cpp-vspecs { display: flex; flex-wrap: wrap; gap: 12px; font-size: 13px; color: #6b7280; }
    .cpp-vspecs span i { margin-right: 4px; color: #9ca3af; }
    .cpp-vactions { display: flex; justify-content: flex-end; gap: 6px; padding: 8px 12px 12px; }
    .cpp-icon-btn { width: 36px; height: 36px; border-radius: 50%; border: 1px solid #e5e7eb; background: #fff; color: #4b5563; display: inline-flex; align-items: center; justify-content: center; }
    .cpp-icon-btn:hover { color: var(--ev-accent); border-color: var(--ev-accent); text-decoration: none; }
    .cpp-icon-btn.danger:hover { color: #dc2626; border-color: #dc2626; }
    .cpp-novehicle { text-align: center; padding: 30px 10px; color: #6b7280; border: 1px dashed #d4d9e3; border-radius: 14px; margin-bottom: 20px; }
    /* Poolmate web's document sections */
    .cpp-doc { background: #fff; border: 1px solid #e9ecf5; border-radius: 14px; padding: 18px 20px; margin-bottom: 16px; }
    .cpp-doc-title { font-size: 17px; font-weight: 600; margin: 0; }
    .cpp-doc-title i { color: var(--ev-accent); margin-right: 6px; }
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
            {{-- Verification (Poolmate's "Identity verification": a section per document, upload boxes with previews) --}}
            <h2 class="cpp-title">{{ trans('lang.cp_docs_title') }}</h2>
            <p class="text-muted" id="cpp_docs_help">{{ $needsDocs ? trans('lang.cp_docs_help_needed') : trans('lang.cp_docs_help_optional') }}</p>
            @if (!$types)
                <div class="alert alert-info" id="cpp_docs_none">{{ trans('lang.cp_docs_none_defined') }}</div>
            @else
                <form method="POST" action="{{ route('carpool.profile.documents') }}" id="cppDocsForm">
                    @csrf
                    @foreach ($types as $did => $t)
                        @php $sent = $mine[$did] ?? null; $st = $sent['status'] ?? 'none'; $locked = $st === 'approved'; @endphp
                        <div class="cpp-doc" id="doc_{{ $did }}">
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap:8px">
                                <h3 class="cpp-doc-title"><i class="fa fa-file-text-o"></i>{{ $t['title'] }}</h3>
                                <span class="badge badge-{{ $docBadge[$st][0] }} px-3 py-2">{{ trans('lang.' . $docBadge[$st][1]) }}</span>
                            </div>
                            @if ($st === 'rejected')<p class="small text-danger mb-2">{{ trans('lang.cp_docs_rejected_help') }}</p>@endif
                            <div class="row">
                                @foreach (['front' => 'frontImage', 'back' => 'backImage'] as $side => $field)
                                    @if ($t[$side . 'Side'])
                                        @php $cur = $st !== 'rejected' && CarpoolProfile::ownFile($sent[$field] ?? '', $uid) ? $sent[$field] : ''; @endphp
                                        <div class="col-md-6 mb-3">
                                            <label class="small font-weight-bold mb-2 d-block">{{ trans('lang.cp_docs_' . $side) }} <span class="text-danger">*</span></label>
                                            {{-- the kept file is shown, not re-sent (only a new upload adds the hidden input) --}}
                                            <div class="cpu-box {{ $locked ? 'cpu-locked' : '' }}" data-folder="carpool_documents" data-name="{{ $side }}[{{ $did }}]" data-max="1" data-prefix="{{ $did }}_{{ $side }}">
                                                @if (!$locked)
                                                    <div class="cpu-drop"><input type="file" accept="image/jpeg,image/png,image/webp" aria-label="{{ $t['title'] }} - {{ trans('lang.cp_docs_' . $side) }}">
                                                        <i class="fa fa-cloud-upload"></i><span>{{ trans('lang.cp_upload_click') }}</span><span class="cpu-hint">{{ trans('lang.cp_upload_hint') }}</span></div>
                                                @endif
                                                <div class="cpu-previews">@if ($cur !== '')<div class="cpu-preview cpu-kept"><a href="{{ $cur }}" target="_blank" rel="noopener"><img src="{{ $cur }}" alt=""></a></div>@endif</div>
                                                <div class="cpu-state"></div>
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
            {{-- My vehicles (Poolmate's cards: the photo, brand and model, the specs; edit, delete) --}}
            <h2 class="cpp-title">{{ trans('lang.cp_prof_tab_vehicles') }}</h2>
            @if ($vehicles)
                <div class="cpp-vlist" id="cpp_cars">
                    @foreach ($vehicles as $vid => $car)
                        @php $ph = array_values(array_filter((array)($car['photos'] ?? []), function ($u) { return is_string($u) && preg_match('#^https://#', $u); })); @endphp
                        <div class="cpp-vcard" id="car_{{ $vid }}">
                            <div class="cpp-vimg">@if ($ph)<img src="{{ $ph[0] }}" alt="">@else<i class="fa fa-car"></i>@endif</div>
                            <div class="cpp-vdetails">
                                <div class="cpp-vtitle">{{ trim(($car['makeName'] ?? '') . ' ' . ($car['modelName'] ?? '')) }}</div>
                                <div class="cpp-vspecs">
                                    @if (isset($vtypes[$car['vehicleTypeId'] ?? '']))<span><i class="fa fa-car"></i>{{ $vtypes[$car['vehicleTypeId']]['name'] ?? '' }}</span>@endif
                                    @if (!empty($car['plateNumber']))<span><i class="fa fa-info-circle"></i>{{ $car['plateNumber'] }}</span>@endif
                                    @if (!empty($car['year']))<span><i class="fa fa-calendar"></i>{{ $car['year'] }}</span>@endif
                                    @if (!empty($car['color']))<span><i class="fa fa-tint"></i>{{ $car['color'] }}</span>@endif
                                    @if (!empty($car['seats']))<span><i class="fa fa-users"></i>{{ trans('lang.cp_veh_seats_n', ['n' => (int)$car['seats']]) }}</span>@endif
                                </div>
                            </div>
                            <div class="cpp-vactions">
                                <a href="{{ route('carpool.profile', ['tab' => 'vehicles', 'edit' => $vid]) }}#cppCarForm" class="cpp-icon-btn" title="{{ trans('lang.cp_edit') }}" aria-label="{{ trans('lang.cp_edit') }}"><i class="fa fa-pencil"></i></a>
                                <form method="POST" action="{{ route('carpool.profile.vehicle.delete', $vid) }}" onsubmit="return confirm({{ json_encode(trans('lang.cp_veh_delete_confirm')) }})">@csrf
                                    <button type="submit" class="cpp-icon-btn danger" title="{{ trans('lang.cp_delete') }}" aria-label="{{ trans('lang.cp_delete') }}"><i class="fa fa-trash"></i></button></form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="cpp-novehicle" id="cpp_no_cars"><i class="fa fa-car" style="font-size:34px;color:#c7cbd4"></i><div class="mt-2">{{ trans('lang.cp_no_vehicle_yet') }}</div></div>
            @endif
            @if (!$showForm)<button type="button" class="cpp-btn" id="cpp_add_car_btn" onclick="document.getElementById('cppCarForm').style.display='';this.style.display='none'">{{ trans('lang.cp_add_new_vehicle') }}</button>@endif
            <div class="cpp-divider"></div>
            <form method="POST" action="{{ $edit ? route('carpool.profile.vehicle', $editId) : route('carpool.profile.vehicle') }}" id="cppCarForm" style="{{ $showForm ? '' : 'display:none' }}">
                @csrf
                @if ($edit)<input type="hidden" name="editId" value="{{ $editId }}">@endif
                <h2 class="cpp-title">{{ $edit ? trans('lang.cp_veh_edit') : trans('lang.cp_add_vehicle') }}</h2>
                <div class="cpp-card">
                    <div class="form-row">
                        <div class="col-md-6 mb-3"><label for="cpp_plate">{{ trans('lang.cp_veh_plate') }} <span class="text-danger">*</span></label><input type="text" class="cpp-plain" id="cpp_plate" name="plateNumber" maxlength="20" value="{{ $v('plateNumber') }}"></div>
                        <div class="col-md-6 mb-3"><label for="cpp_color">{{ trans('lang.cp_veh_color') }} <span class="text-danger">*</span></label><input type="text" class="cpp-plain" id="cpp_color" name="color" maxlength="30" value="{{ $v('color') }}"></div>
                        @if ($vtypes)
                            <div class="col-md-4 mb-3"><label for="cpp_vtype">{{ trans('lang.cp_veh_type') }} <span class="text-danger">*</span></label><select class="cpp-plain" id="cpp_vtype" name="vehicleTypeId"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($vtypes as $tid => $vt)<option value="{{ $tid }}" {{ $v('vehicleTypeId') === $tid ? 'selected' : '' }}>{{ $vt['name'] ?? '' }}</option>@endforeach</select></div>
                        @endif
                        <div class="col-md-4 mb-3"><label for="cpp_make">{{ trans('lang.cp_veh_make') }} <span class="text-danger">*</span></label><select class="cpp-plain" id="cpp_make" name="makeId" data-model="{{ $v('modelId') }}"><option value="">{{ trans('lang.cp_choose') }}</option>@foreach ($makes as $mid => $mn)<option value="{{ $mid }}" {{ $v('makeId') === $mid ? 'selected' : '' }}>{{ $mn }}</option>@endforeach</select></div>
                        <div class="col-md-4 mb-3"><label for="cpp_model">{{ trans('lang.cp_veh_model') }} <span class="text-danger">*</span></label><select class="cpp-plain" id="cpp_model" name="modelId"><option value="">{{ trans('lang.cp_choose') }}</option></select></div>
                        <div class="col-md-3 col-6 mb-3"><label for="cpp_year">{{ trans('lang.cp_veh_year') }} <span class="text-danger">*</span></label><input type="number" class="cpp-plain" id="cpp_year" name="year" min="1980" max="{{ (int)gmdate('Y') + 1 }}" value="{{ $v('year') }}"></div>
                        <div class="col-md-3 col-6 mb-3"><label for="cpp_seats">{{ trans('lang.cp_veh_seats') }} <span class="text-danger">*</span></label><select class="cpp-plain" id="cpp_seats" name="seats">@for ($s = 2; $s <= 9; $s++)<option value="{{ $s }}" {{ (int)$v('seats', 5) === $s ? 'selected' : '' }}>{{ $s }}</option>@endfor</select></div>
                        @if (!$region && $regionChoices)
                            <div class="col-md-6 mb-3"><label for="cpp_region">{{ trans('lang.cp_region') }} <span class="text-danger">*</span></label><select class="cpp-plain" id="cpp_region" name="regionId"><option value="">{{ trans('lang.cp_choose_region') }}</option>@foreach ($regionChoices as $rid => $rn)<option value="{{ $rid }}" {{ $v('regionId') === $rid ? 'selected' : '' }}>{{ $rn }}</option>@endforeach</select></div>
                        @endif
                    </div>
                    <p class="small text-muted">{{ trans('lang.cp_veh_seats_help') }}</p>
                    <label class="d-block font-weight-bold mb-2">{{ trans('lang.cp_veh_photos', ['n' => App\Services\CarpoolPublish::MAX_CAR_PHOTOS]) }} <span class="text-danger">*</span></label>
                    <div class="cpu-box mb-3" data-folder="carpool_vehicles" data-name="photos[]" data-max="{{ App\Services\CarpoolPublish::MAX_CAR_PHOTOS }}" data-prefix="car" id="cpp_car_photos">
                        <div class="cpu-drop"><input type="file" accept="image/jpeg,image/png,image/webp" multiple aria-label="{{ trans('lang.cp_veh_photos', ['n' => App\Services\CarpoolPublish::MAX_CAR_PHOTOS]) }}">
                            <i class="fa fa-cloud-upload"></i><span>{{ trans('lang.cp_upload_click') }}</span><span class="cpu-hint">{{ trans('lang.cp_upload_hint') }}</span></div>
                        <div class="cpu-previews">@foreach ($carPhotos as $ph)<div class="cpu-preview"><img src="{{ $ph }}" alt=""><input type="hidden" name="photos[]" value="{{ $ph }}"><button type="button" class="cpu-rm" aria-label="{{ trans('lang.cp_remove') }}">&times;</button></div>@endforeach</div>
                        <div class="cpu-state"></div>
                    </div>
                    <button type="submit" class="cpp-btn" id="cpp_car_save">{{ trans('lang.cp_veh_save') }}</button>
                    @if ($edit)<a href="{{ route('carpool.profile', ['tab' => 'vehicles']) }}" class="btn btn-link">{{ trans('lang.cp_cancel') }}</a>@endif
                </div>
            </form>

        @else
            {{-- Preferences (Poolmate's travel preferences, its bio; the gender for "women only") --}}
            <h2 class="cpp-title">{{ trans('lang.cp_prof_tab_prefs') }}</h2>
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
@include('carpool._uploads', ['uid' => $uid])
<script>
(function () {
    /* the car's model list follows the brand (Carpool > Vehicle Brand / Vehicle Model) */
    var MODELS = {!! json_encode($models) !!}, make = document.getElementById('cpp_make'), model = document.getElementById('cpp_model');
    function fill() {
        if (!make || !model) { return; }
        var want = make.getAttribute('data-model') || model.value; model.length = 1;
        Object.keys(MODELS).forEach(function (id) { if (MODELS[id].makeId === make.value) { var o = document.createElement('option'); o.value = id; o.textContent = MODELS[id].name; if (id === want) { o.selected = true; } model.appendChild(o); } });
        make.setAttribute('data-model', '');
    }
    if (make) { make.addEventListener('change', fill); fill(); }
})();
</script>
