<nav id="main-nav">
    <ul class="second-nav">
        <li> <a href="{{route('search')}}" class="widget-header mr-4 page text-dark">
            <div class="icon d-flex align-items-center">
                <i class="feather-search h6 mr-2 mb-0"></i> <span>{{trans('lang.search')}}</span>
            </div>
        </a></li>
        <li><a href="{{url('/')}}"><i class="fa fa-home mr-2"></i> {{trans('lang.home_page')}}</a></li>
        @auth
            <li><a href="{{route('offers')}}" class="widget-header mr-4 page text-dark offer-link">
                <div class="icon d-flex align-items-center">
                    <img alt="#" class="img-fluid mr-2"
                                                                            src="{{asset('img/discount.png')}}">
                    <span>{{trans('lang.offers')}}</span>
                </div>
            </a></li>
            <li> <a href="{{route('checkout')}}" class="widget-header mr-4 page text-dark">
                <div class="icon d-flex align-items-center">
                    <i class="feather-shopping-cart h6 mr-2 mb-0"></i> <span>{{trans('lang.cart')}}</span>
                </div>
            </a></li>
            @if(@$_COOKIE['service_type'] == "Parcel Delivery Service")
                <li><a href="{{route('parcel_orders')}}"><i class="fa fa-list-ul mr-2"></i> {{trans('lang.my_orders')}}
                    </a></li>
            @elseif(@$_COOKIE['service_type'] == "Rental Service")
                {{-- Car Rental marketplace (client's point 79): it replaces the old rental orders --}}
                <li><a href="{{route('rmw.bookings')}}"><i class="fa fa-car mr-2"></i> {{trans('lang.rmw_my_rentals')}}</a></li>
            @elseif(@$_COOKIE['service_type'] == "Cab Service")
                <li><a href="{{route('my_order')}}" style="display:none"><i class="fa fa-list-ul mr-2"
                                                                          style="display:none"></i> {{trans('lang.my_orders')}}
                    </a></li>
            @elseif(@$_COOKIE['service_type'] == "On Demand Service")
                <li><a href="{{route('my-bookings')}}"><i class="fa fa-list-ul mr-2"></i> {{trans('lang.my_booking')}}</a>
                </li>
            @elseif(@$_COOKIE['service_type'] == "Event Service")
                {{-- F5 --}}
                <li><a href="{{route('my-tickets')}}"><i class="fa fa-ticket mr-2"></i> {{trans('lang.event_my_tickets')}}</a>
                </li>
            @elseif(@$_COOKIE['service_type'] == "Real Estate Service")
                {{-- Real Estate: the client's requests (visit, rent, buy) --}}
                <li><a href="{{route('re.my-requests')}}"><i class="fa fa-home mr-2"></i> {{trans('lang.re_my_requests')}}</a>
                </li>
                {{-- Real Estate RE5: the tenant's leases and rents --}}
                <li><a href="{{route('re.rentals')}}"><i class="fa fa-key mr-2"></i> {{trans('lang.re_my_rentals')}}</a>
                </li>
            @elseif(@$_COOKIE['service_type'] == "Carpool Service")
                {{-- Carpool (OF3 a): the customer's bookings --}}
                <li><a href="{{route('carpool.my-trips')}}"><i class="fa fa-car mr-2"></i> {{trans('lang.cp_my_trips')}}</a>
                </li>
                {{-- Carpool profile (user, 11 Dec, as the Poolmate web): documents, vehicles, preferences; only in the Carpool section --}}
                <li><a href="{{route('carpool.profile')}}"><i class="fa fa-certificate mr-2"></i> {{trans('lang.cp_profile')}}</a>
                </li>
            @elseif(@$_COOKIE['service_type'] == "Travel Service")
                {{-- Travel (second client document, Part 3): the customer's bus tickets --}}
                <li><a href="{{route('trw.trips')}}"><i class="fa fa-bus mr-2"></i> {{trans('lang.trw_my_tickets')}}</a>
                </li>
            @elseif(@$_COOKIE['service_type'] == "Commodities Service")
                {{-- Commodities (second client document, Part 2): my posts, interests and deals; my Commodities documents --}}
                <li><a href="{{route('com.mine')}}"><i class="fa fa-cubes mr-2"></i> {{trans('lang.cm_my')}}</a>
                </li>
                <li><a href="{{route('com.documents')}}"><i class="fa fa-certificate mr-2"></i> {{trans('lang.cm_docs_title')}}</a>
                </li>
            @else
                <li><a href="{{route('my_order')}}"><i class="fa fa-list-ul mr-2"></i> {{trans('lang.my_orders')}}</a>
                </li>
            @endif
            @if(@$_COOKIE['service_type'] == "Cab Service")
                <li><a href="{{route('transactions')}}" style="display:none"><i class="fa fa-list-ol mr-2"
                                                                              style="display:none"></i> {{trans('lang.my_transactions')}}
                    </a></li>
            @else
                <li><a href="{{route('transactions')}}"><i
                                class="fa fa-list-ol mr-2"></i> {{trans('lang.my_transactions')}}</a></li>
            @endif
            @if(@$_COOKIE['service_type'] == "Multivendor Delivery Service" || @$_COOKIE['service_type']=="Ecommerce Service" )
                <li><a href="{{route('favorites')}}"><i
                                class="fa fa-heart mr-2"></i> {{trans('lang.favorite_stores')}}</a></li>
                <li><a href="{{route('favorites.product')}}"><i
                                class="fa fa-heart mr-2"></i> {{trans('lang.favorite_products')}}</a></li>
                <li><a href="{{route('vendors')}}"><i class="fa fa-th-list mr-2"></i> {{trans('lang.all_store')}}</a></li>
                <li><a href="{{route('delivery-address.index')}}"><i
                                class="feather-book mr-2"></i> {{trans('lang.address_book')}}</a></li>
            @endif
            @if(@$_COOKIE['service_type'] == "On Demand Service")
                <li><a href="{{route('ondemand-services')}}"><i
                                class="fa fa-th-list mr-2"></i> {{trans('lang.all_services')}}</a></li>
                <li><a href="{{route('favorites.provider')}}"><i
                                class="fa fa-heart mr-2"></i> {{trans('lang.favorite_providers')}}</a></li>
                <li><a href="{{route('favorites.service')}}"><i
                                class="fa fa-heart mr-2"></i> {{trans('lang.favorite_services')}}</a></li>
                <li><a href="{{route('delivery-address.index')}}"><i
                                class="feather-book mr-2"></i> {{trans('lang.address_book')}}</a></li>
            @endif
            <li><a href="{{route('customize.giftcard')}}"><i class="fa fa-gift mr-2"></i> {{trans('lang.buy_gift_card')}}</a>
            </li>
            <li><a href="{{route('giftcards')}}"><i class="fa fa-gift mr-2"></i> {{trans('lang.my_gift_cards')}}</a></li>
            <li><a href="{{route('subscription.plans')}}"><i class="fa fa-history mr-2"></i> {{trans('lang.subscription_plans_title')}}</a></li>
            @if (@$_COOKIE['dine_in_active'] && @$_COOKIE['dine_in_active'] == 'true')
                <li class="dine_in_menu"><a href="{{route('vendors')}}?dinein=1"><i
                                class="fa fa-list-ul mr-2"></i>{{trans('lang.dine_in_vendor')}}</a></li>
                <li class="dine_in_menu dineinrestaurant_tab "><a href="{{route('my_dinein')}}"><i
                                class="fa fa-list-ul mr-2"></i>{{trans('lang.my_dine_in_requests')}}</a></li>
            @endif
            <li><a href="{{route('profile')}}"><i class="fa fa-user mr-2"></i>{{trans('lang.user_profile')}}</a></li>
            <li><a href="{{route('business_account')}}"><i class="fa fa-briefcase mr-2"></i>{{trans('lang.business_account_title')}}</a></li>
            <li><a href="{{route('payment_methods')}}"><i class="fa fa-credit-card mr-2"></i>{{trans('lang.payment_methods_title')}}</a></li>
            <li><a href="{{route('contact_us')}}"><i class="fa fa-phone mr-2"></i>{{trans('lang.contact_us')}}</a></li>
            <li><a href="{{route('logout')}}"
                   onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i
                            class="fa fa-sign-out mr-2"></i>{{trans('lang.logout')}}</a></li>
            <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                @csrf
            </form>
            <li><p class="referral_code"></p></li>
        @else
            <li><a href="{{route('contact_us')}}"><i class="fa fa-phone mr-2"></i>{{trans('lang.contact_us')}}</a></li>
            @if(@$_COOKIE['service_type'] == "Multivendor Delivery Service" ||  @$_COOKIE['service_type']=="Ecommerce Service" )
                <li><a href="{{route('vendors')}}"><i class="fa fa-th-list mr-2"></i> {{trans('lang.all_store')}}</a></li>
            @endif
            @if(@$_COOKIE['service_type'] == "On Demand Service")
                <li><a href="{{route('ondemand-services')}}"><i
                                class="fa fa-th-list mr-2"></i> {{trans('lang.all_services')}}</a></li>
            @endif
            @if (@$_COOKIE['dine_in_active'] && @$_COOKIE['dine_in_active'] == 'true')
                <li class="dine_in_menu"><a href="{{route('vendors')}}?dinein=1"><i
                                class="fa fa-th-list mr-2"></i>{{trans('lang.dine_in_vendor')}}</a></li>
            @endif
            <li><a href="{{route('login')}}"><i class="fa fa-sign-in mr-2"></i>{{trans('lang.login')}}</a></li>
            <li><a href="{{route('signup')}}"><i class="fa fa-user-plus mr-2"></i>{{trans('lang.register')}}</a></li>
        @endauth
        <li><p class="web_version"></p></li>
    </ul>
    <ul class="bottom-nav">
        <li class="email">
            <a class="text-danger" href="{{url('/')}}">
                <p class="h5 m-0"><i class="fa fa-home text-danger"></i></p>
                {{trans('lang.home')}}
            </a>
        </li>
        <li class="ko-fi">
            <a href="{{route('contact_us')}}">
                <p class="h5 m-0"><i class="feather-phone"></i></p>
                {{trans('lang.help')}}
            </a>
        </li>
    </ul>
</nav>
<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{trans('lang.filter')}}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0">
                <div class="siddhi-filter">
                    <div class="filter">
                        <div class="p-3 bg-light border-bottom">
                            <h6 class="m-0">{{trans('lang.SORT_BY')}} </h6>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-radio">
                            <input type="radio" id="customRadio1f" name="location" class="custom-control-input" checked>
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="customRadio1f">{{trans('lang.top_rated')}}</label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-radio">
                            <input type="radio" id="customRadio2f" name="location" class="custom-control-input">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="customRadio2f">{{trans('lang.nearest_me')}} </label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-radio">
                            <input type="radio" id="customRadio3f" name="location" class="custom-control-input">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="customRadio3f"> {{trans('lang.cost_high_to_low')}} </label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-radio">
                            <input type="radio" id="customRadio4f" name="location" class="custom-control-input">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="customRadio4f">{{trans('lang.cost_low_to_high')}} </label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-radio">
                            <input type="radio" id="customRadio5f" name="location" class="custom-control-input">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="customRadio5f"> {{trans('lang.most_popular')}} </label>
                        </div>
                        <div class="p-3 bg-light border-bottom">
                            <h6 class="m-0">{{trans('lang.FILTER')}} </h6>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="defaultCheck1" checked>
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="defaultCheck1">{{trans('lang.open_now')}} </label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="defaultCheck2">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="defaultCheck2">{{trans('lang.credit_cards')}} </label>
                        </div>
                        <div class="custom-control border-bottom px-0  custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="defaultCheck3">
                            <label class="custom-control-label py-3 w-100 px-3"
                                   for="defaultCheck3">{{trans('lang.alcohol_served')}} </label>
                        </div>
                        <div class="p-3 bg-light border-bottom">
                            <h6 class="m-0">{{trans('lang.ADDITIONAL_FILTERS')}} </h6>
                        </div>
                        <div class="px-3 pt-3">
                            <input type="range" class="custom-range" min="0" max="100" name="minmax">
                            <div class="form-row">
                                <div class="form-group col-6">
                                    <label>{{trans('lang.min')}} </label>
                                    <input class="form-control" placeholder="$0" type="number">
                                </div>
                                <div class="form-group text-right col-6">
                                    <label>{{trans('lang.max')}} </label>
                                    <input class="form-control" placeholder="$1,0000" type="number">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer p-0 border-0">
                <div class="col-6 m-0 p-0">
                    <button type="button" class="btn border-top btn-lg btn-block"
                            data-dismiss="modal">{{trans('lang.close')}}</button>
                </div>
                <div class="col-6 m-0 p-0">
                    <button type="button" class="btn btn-primary btn-lg btn-block">{{trans('lang.apply')}}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script type="text/javascript">
    var database = firebase.firestore();
    var version = database.collection('settings').doc("Version");
    version.get().then(async function (snapshots) {
        var version_data = snapshots.data();
        if (version_data == undefined) {
            database.collection('settings').doc('Version').set({});
        }
        try {
            $('.web_version').html("V:" + version_data.web_version);
        } catch (error) {
        }
    });
</script>