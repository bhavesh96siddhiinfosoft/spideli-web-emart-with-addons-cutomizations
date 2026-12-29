<header class="section-header">
    <?php
    if (Session::get('takeawayOption') == 'true' || Session::get('takeawayOption') == true) {
        $takeaway_options = true;
    } else {
        $takeaway_options = false;
    }
    ?>
    <script>
        <?php if ($takeaway_options) { ?>
        var takeaway_options = true;
        <?php } else { ?>
        var takeaway_options = false;
        <?php } ?>
        function takeAwayOnOff(takeAway) {
            var check_val;
            if (takeaway_options == true) {
                if (takeAway.checked == false) {
                    let isExecuted = confirm("{{trans('lang.take_away_select_error')}}");
                    if (isExecuted) {
                    } else {
                        return false;
                    }
                }
            }
            if (takeAway.checked == true) {
                check_val = true;
                takeaway_options = true;
            } else {
                check_val = false;
                takeaway_options = false;
            }
            $.ajax({
                data: {
                    takeawayOption: check_val,
                    "_token": "{{ csrf_token() }}",
                },
                url: '/takeaway',
                type: 'POST',
                success: function (result) {
                    result = $.parseJSON(result);
                    location.reload();
                }
            });
        }
    </script>
    <section class="header-main shadow-sm bg-white">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-2">
                    <a href="{{url('/')}}" class="brand-wrap mb-0">
                        <img alt="#" class="img-fluid" src="{{asset('img/spideli_dark_logo.png')}}" id="logo_web">
                    </a>
                </div>
                <div class="col-3 d-flex align-items-center m-none head-search">
                    <div class="dropdown ml-4">
                        <a class="text-dark dropdown-toggle d-flex align-items-center p-0" href="#" id="navbarDropdown"
                           role="button" aria-haspopup="true" aria-expanded="false">
                            <div class="head-loc" onclick="getCurrentLocation('reload')">
                           
                                <i class="feather-map-pin mr-2 bg-light rounded-pill p-2 icofont-size"></i>
                            </div>
                            <div>
                                <input id="user_locationnew" type="text" size="50" class="pac-target-input">

                            </div>
                        </a>
                    </div>
                    {{-- The visitor's region; F98: click to choose or change it (footer: regionPrompt). --}}
                    <span class="active-region-code" aria-live="polite"></span>
                </div>
                <div class="col-7 header-right">
                    <div class="d-flex align-items-center justify-content-end pr-5">
                        <?php if (@$_COOKIE['service_type'] == 'On Demand Service'){ ?>
                        <a href="{{route('ondemand-search')}}" class="widget-header mr-4 text-dark">
                            <div class="icon d-flex align-items-center">
                                <i class="feather-search h6 mr-2 mb-0"></i> <span>{{trans('lang.search')}}</span>
                            </div>
                        </a>
                        <?php }
                        if (@$_COOKIE['service_type'] == 'Multivendor Delivery Service' || @$_COOKIE['service_type'] == 'Ecommerce Service'){
                            ?>
                        <a href="{{route('search')}}" class="widget-header mr-4 text-dark">
                            <div class="icon d-flex align-items-center">
                                <i class="feather-search h6 mr-2 mb-0"></i> <span>{{trans('lang.search')}}</span>
                            </div>
                        </a>
                        <?php } ?>
                        <a href="{{route('offers')}}" class="widget-header mr-4 text-dark offer-link">
                            <div class="icon d-flex align-items-center">
                                <img alt="#" class="img-fluid mr-2" src="{{asset('img/discount.png')}}">
                                <span>{{trans('lang.offers')}}</span>
                            </div>
                        </a>
                        @auth
                        @else
                            <a href="{{route('login')}}" class="widget-header mr-4 text-dark m-none">
                                <div class="icon d-flex align-items-center">
                                    <i class="feather-user h6 mr-2 mb-0"></i> <span>{{trans('lang.sign_in')}}</span>
                                </div>
                            </a>
                        @endauth
                        <div class="dropdown mr-4 m-none">
                            <a href="#" class="dropdown-toggle text-dark py-3 d-block" id="dropdownMenuButton"
                               data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            </a>
                            <div class="dropdown-menu dropdown-menu-right" aria-labelledby="dropdownMenuButton">
                                @auth
                                    <a class="dropdown-item" href="{{route('profile')}}">{{trans('lang.my_account')}}</a>
                                    <a class="dropdown-item" href="{{route('business_account')}}">{{trans('lang.business_account_title')}}</a>
                                    <a class="dropdown-item" href="{{route('payment_methods')}}">{{trans('lang.payment_methods_title')}}</a>
                                    <?php
                                    if (@$_COOKIE['service_type'] == "Multivendor Delivery Service" || @$_COOKIE['service_type'] == 'Ecommerce Service') {
                                        ?>
                                    <a class="dropdown-item" href="{{route('vendors')}}">{{trans('lang.all_store')}}</a>
                                        <?php
                                    }
                                    if (@$_COOKIE['service_type'] == "On Demand Service") {
                                        ?>
                                    <a class="dropdown-item"
                                       href="{{route('ondemand-services')}}">{{trans('lang.all_services')}}</a>
                                        <?php
                                    }
                                    ?>
                                    @if (@$_COOKIE['dine_in_active'] && @$_COOKIE['dine_in_active'] == 'true')
                                        <a class="dropdown-item dine_in_menu"
                                           href="{{route('vendors')}}?dinein=1">{{trans('lang.dine_in_vendor')}}</a>
                                    @endif
                                    <a class="dropdown-item"
                                       href="{{ route('deliveryofsupport') }}">{{trans('lang.delivery_support')}}</a>
                                    <a class="dropdown-item"
                                       href="{{route('contact_us')}}">{{trans('lang.contact_us')}}</a>
                                    <a class="dropdown-item" href="{{ route('terms') }}">{{trans('lang.terms_use')}}</a>
                                    <a class="dropdown-item"
                                       href="{{ route('privacy') }}">{{trans('lang.privacy_policy')}}</a>
                                    <a class="dropdown-item" href="{{ route('logout') }}" onclick="event.preventDefault();
                                             document.getElementById('logout-form').submit();">{{trans('lang.logout')}}</a>
                                @else
                                    <?php
                                    if (@$_COOKIE['service_type'] == "Multivendor Delivery Service" || @$_COOKIE['service_type'] == 'Ecommerce Service') {
                                        ?>
                                    <a class="dropdown-item" href="{{route('vendors')}}">{{trans('lang.all_store')}}</a>
                                        <?php
                                    }
                                    if (@$_COOKIE['service_type'] == "On Demand Service") {
                                        ?>
                                    <a class="dropdown-item"
                                       href="{{route('ondemand-services')}}">{{trans('lang.all_services')}}</a>
                                        <?php
                                    }
                                    ?>
                                    @if (@$_COOKIE['dine_in_active'] && @$_COOKIE['dine_in_active'] == 'true')
                                        <a class="dropdown-item dine_in_menu"
                                           href="{{route('vendors')}}?dinein=1">{{trans('lang.dine_in_vendor')}}</a>
                                    @endif
                                    <a class="dropdown-item"
                                       href="{{ route('deliveryofsupport') }}">{{trans('lang.delivery_support')}}</a>
                                    <a class="dropdown-item"
                                       href="{{route('contact_us')}}">{{trans('lang.contact_us')}}</a>
                                    <a class="dropdown-item" href="{{ route('terms') }}">{{trans('lang.terms_use')}}</a>
                                    <a class="dropdown-item"
                                       href="{{ route('privacy') }}">{{trans('lang.privacy_policy')}}</a>
                                @endauth
                            </div>
                        </div>
                        <?php if (@$_COOKIE['service_type'] == "Multivendor Delivery Service" || @$_COOKIE['service_type'] == 'Ecommerce Service'){ ?>
                        <a href="{{route('checkout')}}" class="widget-header mr-4 text-dark">
                            <div class="icon d-flex align-items-center">
                                <i class="feather-shopping-cart h6 mr-2 mb-0"></i> <span>{{trans('lang.cart')}}</span>
                            </div>
                        </a>
                        <?php } ?>
                        <?php if (@$_COOKIE['service_type'] == 'Multivendor Delivery Service') {
                        if (Session::get('takeawayOption') == "true") { ?>
                        <div class="icon d-flex align-items-center text-dark takeaway-div">
                                    <span class="takeaway-btn">
                                        <i class="fa fa-car h6 mr-1 mb-0"></i> <span> {{trans('lang.take_away')}} </span>
                                        <input type="checkbox" onclick="takeAwayOnOff(this)"
                                               <?php if (Session::get('takeawayOption') == "true") { ?> checked <?php } ?>> <span
                                                class="slider round"></span>
                                    </span>
                        </div>
                        <?php } else { ?>
                        <div class="icon d-flex align-items-center text-dark takeaway-div">
                                    <span class="takeaway-btn">
                                        <i class="fa fa-car h6 mr-1 mb-0"></i> <span> {{trans('lang.delivery')}} </span>
                                        <input type="checkbox" onclick="takeAwayOnOff(this)"> <span
                                                class="slider round"></span>
                                    </span>
                        </div>
                        <?php } ?>
                        <?php } ?>
                        <div style="visibility: hidden;"
                             class="language-list icon d-flex align-items-center text-dark ml-2"
                             id="language_dropdown_box">
                            <div class="language-select">
                                <i class="feather-globe"></i>
                            </div>
                            <div class="language-options">
                                <select class="form-control changeLang text-dark" id="language_dropdown"></select>
                            </div>
                        </div>
                        <a class="toggle" href="#">
                            <span></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</header>
<div class="d-none">
    <div class="bg-primary p-3">
        <a class="toggle togglew toggle-2" href="#"><span></span></a>
        <a href="{{url('/')}}" class="mobile-logo brand-wrap mb-0">
            <img alt="#" class="img-fluid" src="{{asset('img/spideli_dark_logo.png')}}">
        </a>

        <!--  Start -->
        <div class="mobile-header-loc-lang d-flex align-items-center justify-content-between pt-3">  
            <?php if (Session::get('takeawayOption') == "true") { ?>
                            <div class="icon d-flex align-items-center text-dark takeaway-div">
                                            <span class="takeaway-btn">
                                                <i class="fa fa-car h6 mr-1 mb-0"></i> <span> {{trans('lang.take_away')}} </span>
                                                <input type="checkbox" onclick="takeAwayOnOff(this)"
                                                       <?php if (Session::get('takeawayOption') == "true") { ?> checked <?php } ?>> <span
                                                        class="slider round"></span>
                                                </span>
                            </div>
                        <?php } else { ?>
                            <div class="icon d-flex align-items-center text-dark takeaway-div">
                                        <span class="takeaway-btn">
                                            <i class="fa fa-car h6 mr-1 mb-0"></i> <span> {{trans('lang.delivery')}} </span>
                                            <input type="checkbox" onclick="takeAwayOnOff(this)"> <span
                                                    class="slider round"></span>
                                            </span>
                            </div>
                        <?php } ?>
             <div class="language-list icon d-flex align-items-center text-light w-50" id="language_dropdown_box"> 
                <div class="language-select mr-2">
                    <i class="feather-globe"></i>
                </div>
               <div class="language-options">
                    <select class="form-control changeLang text-dark" id="language_dropdown2"></select>
                </div>
            </div>           
        </div>
        
        <div class="mobile-set-location d-flex align-items-center head-search pt-1 mt-3">
            <div class="dropdown">
                <a class="text-dark dropdown-toggle d-flex align-items-center p-0" href="#" id="navbarDropdown"
                   role="button" aria-haspopup="true" aria-expanded="false">
                    <div class="head-loc" onclick="getCurrentLocation('reload')">
                        <i class="feather-map-pin mr-2 bg-light rounded-pill p-2 icofont-size"></i></div>
                    <div>
                        <input id="user_locationnew_mobile" type="text" size="50" class="user_locationnew pac-target-input">
                    </div>
                </a>
            </div>
            {{-- The visitor's region; F98: click to choose or change it (footer: regionPrompt). --}}
            <span class="active-region-code" aria-live="polite"></span>
    </div>
   <!--  End -->
    </div>
</div>