@include('layouts.app')
@include('layouts.header')
<div class="container position-relative extra-page">
    <div class="col-md-12 mb-3 mt-5 pb-5 pt-3">
        <div class="privacy"></div>
    </div>
</div>
@include('layouts.footer');
<script src="{{ asset('js/spideli-legal.js') }}?v=1"></script>
<script>
    ('user_uuid  ' + user_uuid);
    var id = user_uuid;
    var database = firebase.firestore();
    var ref = database.collection('settings').doc('privacyPolicy');
    $(document).ready(function () {
        ref.get().then(async function (snapshots) {
            var user = snapshots.data();
            (user);
            $(".privacy").html(spideliLegal.pick(user, 'privacy_policy', @json($legalFor ?? 'customer')));   // F51: this app's text
            jQuery("#data-table_processing").hide();
        })
    });
</script>