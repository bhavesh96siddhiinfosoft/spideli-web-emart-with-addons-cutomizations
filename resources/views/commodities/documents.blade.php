@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Commodities documents (C1, as the carpool profile's Verification): the documents the admin asks for (Document Management,
     type "Commodities customer"), upload boxes for the front / back, then "Send for checking"; the admin approves them, and the
     customer may then post and show interest. Uploads: carpool._uploads, folder commodities_documents/{uid}. --}}
@php
    use App\Services\CommoditiesShop as Shop;
    $docBadge = ['none' => ['secondary', 'cm_doc_st_none'], 'uploaded' => ['warning', 'cm_doc_st_uploaded'], 'approved' => ['success', 'cm_doc_st_approved'], 'rejected' => ['danger', 'cm_doc_st_rejected']];
    $stateCls = ['approved' => 'success', 'pending' => 'warning', 'none' => 'secondary'];
@endphp
<style>
    .cm-doc { background: #fff; border: 1px solid #e9ecf5; border-radius: 14px; padding: 18px 20px; margin-bottom: 16px; }
    .cm-doc-title { font-size: 17px; font-weight: 600; margin: 0; }
    .cm-doc-title i { color: var(--ev-accent); margin-right: 6px; }
</style>
<div class="siddhi-popular">
    <div class="container py-5" style="max-width:1000px">
        <div class="d-flex align-items-center justify-content-between flex-wrap mb-2" style="gap:10px">
            <h3 class="font-weight-bold mb-0">{{ trans('lang.cm_docs_title') }}</h3>
            <span class="badge badge-{{ $stateCls[$state] }} px-3 py-2" id="cm_doc_state">{{ trans('lang.cm_docs_state_' . $state) }}</span>
        </div>
        <p class="text-muted" id="cm_docs_help">{{ trans('lang.cm_docs_help') }}</p>
        @if ($ok)<div class="alert alert-success" id="cm_ok">{{ $ok }}</div>@endif
        @if ($errors_list)<div class="alert alert-danger" id="cm_errors"><ul class="mb-0">@foreach ($errors_list as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
        @if (!$types)
            <div class="alert alert-info" id="cm_docs_none">{{ trans('lang.cm_docs_none_defined') }}</div>
        @else
            <form method="POST" action="{{ route('com.documents.save') }}" id="cmDocsForm">
                @csrf
                @foreach ($types as $did => $t)
                    @php $sent = $mine[$did] ?? null; $st = $sent['status'] ?? 'none'; $locked = $st === 'approved'; @endphp
                    <div class="cm-doc" id="doc_{{ $did }}">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap" style="gap:8px">
                            <h3 class="cm-doc-title"><i class="fa fa-file-text-o"></i>{{ $t['title'] }}</h3>
                            <span class="badge badge-{{ $docBadge[$st][0] }} px-3 py-2">{{ trans('lang.' . $docBadge[$st][1]) }}</span>
                        </div>
                        @if ($st === 'rejected')<p class="small text-danger mb-2">{{ trans('lang.cm_doc_rejected_help') }}</p>@endif
                        <div class="row">
                            @foreach (['front' => 'frontImage', 'back' => 'backImage'] as $side => $field)
                                @if ($t[$side . 'Side'])
                                    @php $cur = $st !== 'rejected' && is_string($sent[$field] ?? null) && preg_match('#^https://#', $sent[$field]) ? $sent[$field] : ''; @endphp
                                    <div class="col-md-6 mb-3">
                                        <label class="small font-weight-bold mb-2 d-block">{{ trans('lang.cm_docs_' . $side) }} <span class="text-danger">*</span></label>
                                        <div class="cpu-box {{ $locked ? 'cpu-locked' : '' }}" data-folder="{{ Shop::DOC_FOLDER }}" data-name="{{ $side }}[{{ $did }}]" data-max="1" data-prefix="{{ $did }}_{{ $side }}">
                                            @if (!$locked)
                                                <div class="cpu-drop"><input type="file" accept="image/jpeg,image/png,image/webp" aria-label="{{ $t['title'] }} - {{ trans('lang.cm_docs_' . $side) }}">
                                                    <i class="fa fa-cloud-upload"></i><span>{{ trans('lang.cm_upload_click') }}</span><span class="cpu-hint">{{ trans('lang.cm_upload_hint') }}</span></div>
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
                @if ($state !== 'approved' || array_filter($types, function ($t, $did) use ($mine) { return ($mine[$did]['status'] ?? '') !== 'approved'; }, ARRAY_FILTER_USE_BOTH))
                    <button type="submit" class="btn btn-primary" id="cm_docs_submit">{{ trans('lang.cm_docs_submit') }}</button>
                    <p class="small text-muted mt-2">{{ trans('lang.cm_docs_after') }}</p>
                @endif
            </form>
        @endif
        <a href="{{ route('com.mine') }}" class="small d-inline-block mt-3">&larr; {{ trans('lang.cm_my') }}</a>
    </div>
</div>
@include('layouts.footer')
@include('carpool._uploads', ['uid' => $uid])
@include('layouts.nav')
