@include('layouts.app')
<div class="home" id="home"></div>
<script type="text/javascript">
    var is_layer = 1;
</script>
@include('layouts.footer')
<script type="text/javascript">
    jQuery("#overlay").show();
    var placeholderImageRef = database.collection('settings').doc('placeHolderImage');
    var placeholderImageSrc = '';
    /* F62: the section's name in the visitor's language (names.fr in French, else the English one). */
    function spideliLayerName(o) { var lang = String(document.documentElement.lang || 'en').slice(0, 2); var n = (o && o.names) || {}; return $('<div>').text((lang === 'fr' && n.fr) ? n.fr : (n.en || o.name || '')).html(); }
    placeholderImageRef.get().then(async function (placeholderImageSnapshots) {
        var placeHolderImageData = placeholderImageSnapshots.data();
        placeholderImageSrc = placeHolderImageData.image;
    })
    var globalSettingsRef = database.collection('settings').doc('globalSettings');
    var homepageTemplateRef = database.collection('settings').doc('homepageTemplate');
    homepageTemplateRef.get().then(async function (homepageTemplateSnapshots) {
        var homepageTemplateData = homepageTemplateSnapshots.data();
        $('#home').html(homepageTemplateData.homepageTemplate);
        await globalSettingsRef.get().then(async function (globalSettingsSnapshots) {
            var globalSettingsData = globalSettingsSnapshots.data();
            var src_new = globalSettingsData.appLogo;
            $('#logo_web').html('<img alt="#" class="logo_web img-fluid" src="' + src_new + '">');
            $('.location-group .locate-me').attr("onclick", "getCurrentLocation()");
        });
        getSections();
        jQuery("#overlay").hide();
    });
    $(document).ready(function () {
        $(document).on("click", ".cat-slider .cat-item", function (e) {
            $(this).addClass('section-selected').siblings().removeClass('section-selected');
        });
        $(document).on("click", ".btn-continue", function (e) {
            var element = $('.cat-slider .cat-item.section-selected');
            var section_id = element.attr('data-id');
            if ($('#user_locationnew').val() == '') {
                alert('Please select your address');
                return false;
            }
            if (!section_id) {
                alert('Please select your section');
                return false;
            }
            var section_name = element.attr('data-name');
            var section_color = element.attr('data-color');
            var dine_in_active = element.attr('data-dine_in');
            var service_type = element.attr('service_type');
            if (dine_in_active != 'true') {
                dine_in_active = 'false';
            }
            setCookie('section_id', section_id, 365);
            setCookie('section_name', section_name, 365);
            setCookie('section_color', section_color, 365);
            setCookie('dine_in_active', dine_in_active.toString(), 365);
            setCookie('service_type', service_type, 365);
            window.location.href = "<?php echo url('/'); ?>";
        });
    });

    async function getSections() {
        database.collection('sections').where('isActive', '==', true).orderBy('order').get().then(async function (sectionsSnapshot) {
            sections = document.getElementById('sections');
            sections.innerHTML = '';
            sectionshtml = buildHTMLSections(sectionsSnapshot);
            sections.innerHTML = sectionshtml;
            slickcatCarousel();
        })
    }

    function buildHTMLSections(sectionsSnapshot) {
        var html = '';
        var alldata = [];
        sectionsSnapshot.docs.forEach((listval) => {
            var datas = listval.data();
            datas.id = listval.id;
            if (!sectionMatchesRegion(datas)) {
                return;
            }
            alldata.push(datas);
        });
        alldata.forEach((listval) => {
            var val = listval;
            var category_id = val.id;
            var trending_route = "{{ route('category_detail',':id')}}";
            trending_route = trending_route.replace(':id', category_id);
            if (val.sectionImage) {
                photo = val.sectionImage;
            } else {
                photo = placeholderImageSrc;
            }
                html = html + '<div class="cat-item px-2 py-1" data-color="' + val.color + '" service_type="' + val.serviceType + '" data-name="' + spideliLayerName(val) + '" data-dine_in="' + val.dine_in_active + '" data-id="' + val.id + '"><a class="bg-white d-block p-2 text-center shadow-sm cat-link" href="javascript:void(0)"><img alt="#" src="' + photo + '" onerror="this.onerror=null;this.src=\'' + placeholderImageSrc + '\'" class="img-fluid mb-2"><p class="m-0 small">' + spideliLayerName(val) + '</p></a></div>';
        });
        return html;
    }

    function slickcatCarousel() {
        $('.cat-slider').slick({
            slidesToShow: 4,
            arrows: true,
            responsive: [{
                breakpoint: 1199,
                settings: {
                    arrows: true,
                    centerMode: true,
                    centerPadding: '40px',
                    slidesToShow: 4
                }
            }, {
                breakpoint: 992,
                settings: {
                    arrows: true,
                    centerMode: true,
                    centerPadding: '40px',
                    slidesToShow: 3
                }
            }, {
                breakpoint: 768,
                settings: {
                    arrows: true,
                    centerMode: true,
                    centerPadding: '40px',
                    slidesToShow: 2
                }
            },
                {
                    breakpoint: 560,
                    settings: {
                        arrows: false,
                        centerMode: true,
                        centerPadding: '20px',
                        slidesToShow: 2
                    }
                }
            ]
        });
    }

   
</script>