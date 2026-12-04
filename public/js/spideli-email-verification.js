/*
 * F39 (client, 4 Dec 2026): e-mail verification at sign-up.
 *
 * When the admin asks for it (Settings > Document verification > "E-mail verification at sign-up", saved in
 * settings/email_verification {customers, stores, providers}), an account created with an e-mail and a password
 * receives Firebase's verification e-mail, and its profile is marked users/{uid}.emailVerificationRequired = true.
 * Such an account signs in only once Firebase says its e-mail is verified (user.emailVerified). Accounts created
 * before, by the admin, a store or a provider, or with Google, Apple or a phone are never marked, so never stopped.
 *
 * The same file in the website, the store panel and the provider panel (Firebase 9 compat or 7: the same calls).
 */
(function (w) {
    function db() {
        return firebase.firestore();
    }

    var EV = {
        /* Is the check on for this kind of account? (customers, stores, providers). Off when the setting cannot be read. */
        required: function (kind) {
            return db().collection('settings').doc('email_verification').get().then(function (snap) {
                var d = snap.exists ? (snap.data() || {}) : {};
                return d[kind] === true;
            }).catch(function () {
                return false;
            });
        },

        /* Firebase sends the e-mail, in the page's language. */
        send: function (user, lang) {
            try {
                if (lang) {
                    firebase.auth().languageCode = lang;
                }
            } catch (e) {
            }
            return user.sendEmailVerification();
        },

        /* Right after the sign-up: send the e-mail, then sign out (the account cannot be used yet). */
        sendAndSignOut: function (user, lang) {
            return EV.send(user, lang).then(function () {
                return true;
            }, function (e) {
                if (w.console) {
                    console.warn('F39: the verification e-mail was not sent', e);
                }
                return false;
            }).then(function (sent) {
                return firebase.auth().signOut().then(function () {
                    return sent;
                });
            });
        },

        /* At login: an account that must verify its e-mail and has not yet. */
        blocked: function (user, profile) {
            return !!(profile && profile.emailVerificationRequired === true && user && user.emailVerified !== true);
        },

        /*
         * At login: says so, with "Resend the e-mail" (signs in again with what the person typed, sends, signs out),
         * and signs out. texts: {notVerified (with :email), resend, resent, failed}.
         */
        show: function (box, texts, email, password, lang) {
            if (!box) {
                return firebase.auth().signOut();
            }
            box.innerHTML = '';
            var p = document.createElement('p');
            p.className = 'spideli-ev-message';
            p.textContent = String(texts.notVerified || '').replace(':email', email);
            box.appendChild(p);
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-link p-0 spideli-ev-resend';
            b.textContent = texts.resend || 'Resend';
            box.appendChild(b);
            var r = document.createElement('div');
            r.className = 'spideli-ev-result';
            box.appendChild(r);
            b.onclick = function () {
                b.disabled = true;
                r.textContent = '';
                firebase.auth().signInWithEmailAndPassword(email, password).then(function (res) {
                    return EV.send(res.user, lang);
                }).then(function () {
                    r.textContent = texts.resent || '';
                }, function () {
                    r.textContent = texts.failed || '';
                    b.disabled = false;
                }).then(function () {
                    return firebase.auth().signOut();
                });
            };
            box.style.display = 'block';
            return firebase.auth().signOut();
        }
    };

    w.spideliEmailVerification = EV;
})(window);
