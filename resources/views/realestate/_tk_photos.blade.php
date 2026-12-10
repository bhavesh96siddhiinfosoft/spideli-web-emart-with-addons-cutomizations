{{-- RE5 repairs: photos for a tenant's report or message, uploaded to Firebase Storage from the browser (script:
     realestate._tk_photos_script); the links are sent with the form as photos[]. Params: $photosId, $max, $old (links). --}}
@php $oldPhotos = array_values(array_filter((array)($old ?? []), function ($u) { return is_string($u) && preg_match(\App\Services\RealEstateRentShop::PROOF, $u); })); @endphp
<div class="form-group mb-0 re-tk-photos" data-max="{{ (int)$max }}" id="{{ $photosId }}">
    <label for="{{ $photosId }}_file">{{ trans('lang.re_tk_photos') }} <small class="text-muted">({{ trans('lang.re_tk_photos_max', ['n' => (int)$max]) }})</small></label>
    <div class="d-flex flex-wrap mb-2 re-tk-list" style="gap:8px">
        @foreach ($oldPhotos as $u)<div class="re-tk-photo" style="position:relative"><img src="{{ $u }}" alt="" style="width:84px;height:64px;object-fit:cover;border-radius:8px"><input type="hidden" name="photos[]" value="{{ $u }}"><button type="button" class="btn btn-sm btn-danger re-tk-rm" style="position:absolute;top:2px;right:2px;padding:0 6px;line-height:1.4" aria-label="{{ trans('lang.re_tk_photo_remove') }}">&times;</button></div>@endforeach
    </div>
    <input type="file" class="form-control re-tk-file" id="{{ $photosId }}_file" accept="image/jpeg,image/png,image/webp" multiple>
    <div class="small mt-1 re-tk-state"></div>
</div>
