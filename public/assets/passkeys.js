// Passkeys in the browser (WebAuthn), for the sign-in page and the profile's Passkeys card.
// The server side is controllers/PasskeyController.php and services/Passkeys.php. No library.
(function () {
    'use strict';
    var supported = !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext);

    function enc(buf) {
        var b = new Uint8Array(buf), s = '';
        for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
        return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function dec(str) {
        var s = atob(str.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((str.length + 3) % 4));
        var b = new Uint8Array(s.length);
        for (var i = 0; i < s.length; i++) b[i] = s.charCodeAt(i);
        return b.buffer;
    }
    function post(url, body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: '' }; });
        });
    }
    function forCreate(o) {
        o.challenge = dec(o.challenge);
        o.user.id = dec(o.user.id);
        (o.excludeCredentials || []).forEach(function (c) { c.id = dec(c.id); });
        return o;
    }
    function forGet(o) {
        o.challenge = dec(o.challenge);
        (o.allowCredentials || []).forEach(function (c) { c.id = dec(c.id); });
        return o;
    }
    function made(c) {
        return {
            id: enc(c.rawId), clientDataJSON: enc(c.response.clientDataJSON), attestationObject: enc(c.response.attestationObject),
            transports: c.response.getTransports ? c.response.getTransports() : []
        };
    }
    function signed(c) {
        return {
            id: enc(c.rawId), clientDataJSON: enc(c.response.clientDataJSON), authenticatorData: enc(c.response.authenticatorData),
            signature: enc(c.response.signature), userHandle: c.response.userHandle ? enc(c.response.userHandle) : ''
        };
    }
    function say(el, text, ok) {
        if (!el) return;
        el.hidden = !text;
        el.className = el.getAttribute('data-class') + (ok ? ' ok' : '');
        var t = el.querySelector('[data-text]') || el;
        t.textContent = text || '';
    }

    // ---- The sign-in page ----------------------------------------------------------------
    var login = document.getElementById('pk-login');
    if (login) {
        var form = login.closest('.auth-card').querySelector('form.auth-form');
        var csrf = form ? form.querySelector('[name=_csrf]').value : '';
        var msgs = JSON.parse(login.getAttribute('data-msgs') || '{}');
        var err = document.getElementById('pk-login-error');
        var btn = login.querySelector('button');
        var waiting = null;
        if (supported) {
            login.hidden = false;
            var run = function (conditional) {
                var opts;
                return post(login.getAttribute('data-options'), { _csrf: csrf }).then(function (r) {
                    if (!r.ok) throw new Error(r.error || msgs.failed);
                    opts = { publicKey: forGet(r.options) };
                    if (conditional) {
                        waiting = new AbortController();
                        opts.mediation = 'conditional';
                        opts.signal = waiting.signal;
                    }
                    return navigator.credentials.get(opts);
                }).then(function (cred) {
                    if (!cred) return null;
                    btn.disabled = true;
                    var remember = form && form.querySelector('[name=remember]');
                    return post(login.getAttribute('data-login'), { _csrf: csrf, credential: signed(cred), remember: remember && remember.checked ? 1 : 0 });
                }).then(function (r) {
                    if (!r) return;
                    if (r.ok) { location.href = r.redirect; return; }
                    btn.disabled = false;
                    throw new Error(r.error || msgs.failed);
                });
            };
            var fail = function (e) {
                btn.disabled = false;
                if (e && e.name === 'AbortError') return;
                say(err, e && e.name === 'NotAllowedError' ? msgs.cancelled : ((e && e.message) || msgs.failed));
            };
            btn.addEventListener('click', function () {
                if (waiting) { waiting.abort(); waiting = null; }
                say(err, '');
                run(false).catch(fail);
            });
            // Passkeys offered in the email field's autofill, where the browser can
            if (PublicKeyCredential.isConditionalMediationAvailable) {
                PublicKeyCredential.isConditionalMediationAvailable().then(function (yes) {
                    if (yes) run(true).catch(function (e) { if (e && e.name !== 'AbortError' && e.name !== 'NotAllowedError') fail(e); });
                }).catch(function () { });
            }
        }
    }

    // ---- The profile's Passkeys card -----------------------------------------------------
    var card = document.getElementById('pk-add');
    if (card) {
        var cmsgs = JSON.parse(card.getAttribute('data-msgs') || '{}');
        var cerr = document.getElementById('pk-add-error');
        var addBtn = card.querySelector('[data-add]');
        var pwBox = document.getElementById('pk-password-box');
        var pw = document.getElementById('pk-password');
        var token = card.getAttribute('data-csrf');
        if (!supported) {
            addBtn.disabled = true;
            say(cerr, cmsgs.unsupported);
        }
        addBtn.addEventListener('click', function () {
            say(cerr, '');
            if (pwBox && pwBox.hidden) { pwBox.hidden = false; pw.focus(); return; }
            addBtn.disabled = true;
            post(card.getAttribute('data-options'), { _csrf: token, password: pw ? pw.value : '' }).then(function (r) {
                if (!r.ok) {
                    if (r.password && pw) { pw.value = ''; pw.focus(); }
                    throw new Error(r.error || cmsgs.failed);
                }
                if (pwBox) pwBox.hidden = true;
                return navigator.credentials.create({ publicKey: forCreate(r.options) });
            }).then(function (cred) {
                return post(card.getAttribute('data-add-url'), { _csrf: token, credential: made(cred) });
            }).then(function (r) {
                if (!r.ok) throw new Error(r.error || cmsgs.failed);
                var to = new URL(r.redirect, location.href);
                if (to.pathname !== location.pathname) { location.href = to.href; return; }
                location.hash = to.hash;
                location.reload();
            }).catch(function (e) {
                addBtn.disabled = false;
                if (e && e.name === 'InvalidStateError') { say(cerr, cmsgs.already); return; }
                say(cerr, e && e.name === 'NotAllowedError' ? cmsgs.cancelled : ((e && e.message) || cmsgs.failed));
            });
        });
        if (pw) pw.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addBtn.click(); } });
    }

    // Rename: the form under a passkey, opened by its button (works without passkey support too)
    Array.prototype.forEach.call(document.querySelectorAll('[data-rename]'), function (b) {
        b.addEventListener('click', function () {
            var f = document.getElementById(b.getAttribute('data-rename'));
            if (!f) return;
            f.hidden = !f.hidden;
            b.setAttribute('aria-expanded', f.hidden ? 'false' : 'true');
            if (!f.hidden) { var i = f.querySelector('input[name=name]'); i.focus(); i.select(); }
        });
    });
})();
