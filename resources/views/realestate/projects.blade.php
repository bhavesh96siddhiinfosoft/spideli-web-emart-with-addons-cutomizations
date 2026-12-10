@include('layouts.app')
@include('layouts.header')
@include('events._styles')
{{-- Real Estate RE6: the public construction projects of the Real Estate section (D35: the basics only) and their pre-sale
     units; the region filter is applied in the browser, as on the Real Estate home. --}}
<div class="siddhi-home-page realestate-home">
    <div class="ecommerce-content multi-vendore-content section-content">
        <section class="all-stores-section">
            <div class="container pt-4">
                <div class="title d-flex align-items-center flex-wrap">
                    <h5 class="mr-3">{{ trans('lang.rps_title') }}</h5>
                    <span class="see-all ml-auto"><a href="{{ url('/') }}">{{ trans('lang.rps_back_home') }}</a></span>
                </div>
                <p class="text-muted">{{ trans('lang.rps_intro') }}</p>
                @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
                <div class="row spd-ev-grid" id="all_projects">
                    @foreach ($projects as $p)@include('realestate._project_card', ['p' => $p])@endforeach
                </div>
                <div class="text-center py-5" id="no_projects" style="{{ $projects ? 'display:none' : '' }}">
                    <img src="{{ asset('img/realestate_placeholder.png') }}" alt="" style="width:140px;opacity:.85">
                    <p class="text-muted mt-3 mb-0">{{ trans('lang.rps_none') }}</p>
                </div>
            </div>
        </section>
    </div>
</div>
@include('layouts.footer')
@include('layouts.nav')
<script type="text/javascript">
    $(document).ready(async function () {
        /* the customer's region: a project of another region is not shown; no region = all */
        try {
            var region = typeof getActiveRegionId === 'function' ? await getActiveRegionId() : '';
            if (region) {
                $('.re-project-card').each(function () {
                    var r = $(this).data('region');
                    if (r && r !== region) { $(this).remove(); }
                });
            }
        } catch (e) {
            console.log('real estate projects region', e);
        }
        if (!$('#all_projects .re-project-card').length) { $('#no_projects').show(); }
    });
</script>
