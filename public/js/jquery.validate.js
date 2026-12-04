
var firebaseConfig = {
    apiKey: $.decrypt($.cookie('XSRF-TOKEN-AK')),
    authDomain: $.decrypt($.cookie('XSRF-TOKEN-AD')),
    databaseURL: $.decrypt($.cookie('XSRF-TOKEN-DU')),
    projectId: $.decrypt($.cookie('XSRF-TOKEN-PI')),
    storageBucket: $.decrypt($.cookie('XSRF-TOKEN-SB')),
    messagingSenderId: $.decrypt($.cookie('XSRF-TOKEN-MS')),
    appId: $.decrypt($.cookie('XSRF-TOKEN-AI')),
    measurementId: $.decrypt($.cookie('XSRF-TOKEN-MI'))
}

firebase.initializeApp(firebaseConfig); 

/* F37 (4 Dec 2026): start Firebase sign-in on every page. Firestore only sends the signed-in
 * person with a save when sign-in was started on that page (firebase.auth()); otherwise every
 * save from a page other than login / profile reached Firebase as "not signed in", and the
 * admin's System log could not say who did it. Started again when the page has loaded, for a
 * page that loads the sign-in library after this file. */
(function () {
    function start() {
        try {
            if (typeof firebase !== 'undefined' && typeof firebase.auth === 'function') {
                firebase.auth();
                return true;
            }
        } catch (e) {
        }
        return false;
    }
    if (!start()) {
        document.addEventListener('DOMContentLoaded', start);
    }
})();