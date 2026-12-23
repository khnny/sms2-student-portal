/* Inactivity sign-out: warns before the portal signs the student out, and keeps what was typed in a form.
   The server enforces the same limit (portal_logged_in in src/core/bootstrap.php); this is the friendly side of it. */
(function () {
    var body = document.body;
    var idle = parseInt(body.getAttribute('data-sp-idle'), 10) * 1000;
    if (!idle) return;
    var warn = Math.min(120000, idle / 2);
    var pingEvery = Math.min(60000, idle / 4);
    var user = body.getAttribute('data-sp-user');
    var page = body.getAttribute('data-sp-page');
    var csrf = body.getAttribute('data-sp-csrf');
    var KEY = 'portal-activity-' + user;

    /* ------------------------------------------------------------ activity, shared by every open tab */
    var last = Date.now();
    var pinged = Date.now();
    var ending = false;
    var share = function () { try { localStorage.setItem(KEY, String(last)); } catch (e) {} };
    var latest = function () {
        try { last = Math.max(last, parseInt(localStorage.getItem(KEY), 10) || 0); } catch (e) {}
        return last;
    };
    share();

    var ping = function () {
        pinged = Date.now();
        var data = new URLSearchParams();
        data.set('csrf', csrf);
        return fetch('session.php', { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) {
            if (r.status === 401) { leave('login.php'); }
        }, function () { /* offline: the next activity tries again */ });
    };
    var leave = function (url) {
        if (ending) return;
        ending = true;
        window.location.href = url;
    };

    /* ------------------------------------------------------------ warning */
    var box = document.getElementById('spIdle');
    var ring = box && box.querySelector('[data-sp-idle-ring]');
    var text = box && box.querySelector('[data-sp-idle-left]');
    var say = box && box.querySelector('[data-sp-idle-say]');
    var title = document.title;
    var open = false;
    var spoken = 0;

    var onActivity = function () {
        if (open || ending) return; // once the warning shows, only its button keeps the session
        last = Date.now();
        if (last - pinged >= pingEvery) { share(); ping(); }
    };
    ['pointerdown', 'keydown', 'input', 'wheel', 'touchstart'].forEach(function (ev) {
        document.addEventListener(ev, onActivity, { passive: true });
    });

    var signOut = function (reason) {
        if (ending) return;
        ending = true;
        var form = document.createElement('form');
        form.method = 'post';
        form.action = 'logout.php';
        var fields = { csrf: csrf, reason: reason, page: page };
        Object.keys(fields).forEach(function (k) {
            var input = document.createElement('input');
            input.type = 'hidden'; input.name = k; input.value = fields[k];
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
    };

    var show = function (on) {
        if (open === on) return;
        open = on;
        spoken = 0;
        document.title = title;
        if (!box) return;
        if (on) { box.showModal(); box.querySelector('[data-sp-idle-stay]').focus(); } else { box.close(); }
    };
    if (box) {
        // A <dialog>, so it also comes on top of a research window. Only its buttons may close it.
        box.addEventListener('cancel', function (ev) { ev.preventDefault(); });
        box.addEventListener('close', function () { if (open && !ending) { box.showModal(); } });
        box.querySelector('[data-sp-idle-stay]').addEventListener('click', function () {
            last = Date.now();
            share();
            show(false);
            ping();
        });
        box.querySelector('[data-sp-idle-out]').addEventListener('click', function () { clearDrafts(); signOut(''); });
    }

    var check = function () {
        if (ending) return;
        var left = idle - (Date.now() - latest());
        if (left <= 0) { signOut('idle'); return; }
        if (left > warn) { show(false); return; }
        show(true);
        var s = Math.ceil(left / 1000);
        var clock = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
        if (text) { text.textContent = clock; }
        if (ring) { ring.style.setProperty('--left', String(left / warn * 100)); ring.classList.toggle('is-low', s <= 30); }
        document.title = '(' + clock + ') Still there?';
        var mark = s <= 10 ? 10 : s <= 30 ? 30 : 60 * Math.ceil(s / 60);
        if (say && mark !== spoken) {
            spoken = mark;
            say.textContent = 'You will be signed out in ' + (mark >= 60 ? mark / 60 + (mark === 60 ? ' minute' : ' minutes') : mark + ' seconds') + '.';
        }
    };
    setInterval(check, 1000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });

    /* ------------------------------------------------------------ drafts
       Typed text only, never files, kept in this browser tab (sessionStorage) for this student and page.
       Cleared when the form is sent, when the student discards it, and on sign-out. */
    var PREFIX = 'portal-draft-';
    var clearDrafts = function () {
        try {
            Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf(PREFIX) === 0) sessionStorage.removeItem(k); });
        } catch (e) {}
    };
    var signout = document.querySelector('[data-sp-signout]');
    if (signout) { signout.addEventListener('submit', clearDrafts); }

    var fieldsOf = function (form) {
        return Array.prototype.filter.call(form.elements, function (f) {
            return f.name && !f.disabled && !/^(hidden|password|file|submit|button|reset)$/.test(f.type);
        });
    };

    /* Keeps the typed text of the forms in `root` as the draft of `page`, and puts an earlier draft back.
       Also used for the windows of My Research; `reload` draws the forms again after a draft is discarded. */
    window.portalDrafts = function (root, page, reload) {
        var draftKey = PREFIX + user + '-' + page;
        var clear = function () { try { sessionStorage.removeItem(draftKey); } catch (e) {} };
        var forms = Array.prototype.filter.call(root.querySelectorAll('form'), function (f) { return f.method === 'post' && fieldsOf(f).length; });
        if (root.querySelector('[data-sp-flash="success"]')) { clear(); }
        if (!forms.length) return { clear: clear };

        var saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(draftKey)); } catch (e) {}
        var draft = saved && typeof saved === 'object' ? saved : {};
        // A field is found again by its form, name and position, so repeated names (group members) work.
        var each = function (fn) {
            forms.forEach(function (form, i) {
                var seen = {};
                fieldsOf(form).forEach(function (f) {
                    seen[f.name] = (seen[f.name] || 0) + 1;
                    fn(f, i + '|' + f.name + '|' + seen[f.name], form);
                });
            });
        };

        var restored = null;
        each(function (f, id, form) {
            if (!(id in draft)) return;
            var isBox = f.type === 'radio' || f.type === 'checkbox';
            if (isBox ? f.checked === draft[id] : f.value === draft[id]) return;
            if (f.tagName === 'SELECT' && !Array.prototype.some.call(f.options, function (o) { return o.value === draft[id] && !o.disabled; })) return;
            if (isBox) { f.checked = draft[id]; } else { f.value = draft[id]; }
            f.dispatchEvent(new Event('change', { bubbles: true }));
            restored = restored || form;
        });
        if (restored) {
            var note = document.createElement('div');
            note.className = 'sp-draft';
            note.setAttribute('role', 'status');
            note.innerHTML = '<span><i class="fa-solid fa-clock-rotate-left me-2" aria-hidden="true"></i>We brought back what you typed earlier. Choose your file again if you had one.</span>';
            var discard = document.createElement('button');
            discard.type = 'button';
            discard.className = 'btn btn-link';
            discard.textContent = 'Discard it';
            discard.addEventListener('click', function () { clear(); reload(); });
            note.appendChild(discard);
            restored.insertBefore(note, restored.firstChild);
        }

        var store = function () {
            var now = {};
            each(function (f, id) { now[id] = f.type === 'radio' || f.type === 'checkbox' ? f.checked : f.value; });
            try { sessionStorage.setItem(draftKey, JSON.stringify(now)); } catch (e) {}
        };
        forms.forEach(function (form) { form.addEventListener('input', store); form.addEventListener('change', store); });
        return { clear: clear };
    };
    if (page.indexOf('crad/step.php') === 0) {
        window.portalDrafts(document.querySelector('.sp-main'), page, function () { window.location.reload(); });
    }
})();
