/* My Research: opens a research step in a window over the page.
   The window shows crad/step.php?do=<key>&view=window and sends its forms to the same address, so every check,
   message and API call is the one the step page uses. A link to a step still opens the full page when it is
   opened in a new tab, or when this script does not run. */
(function () {
    var grid = document.querySelector('[data-rw-grid]');
    if (!grid || !window.HTMLDialogElement || !window.fetch) { return; }

    var DRAWER = ['panel', 'clearance'];
    var SMALL = ['assignment', 'registry', 'repository'];
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');

    /* ------------------------------------------------------------ the window */
    var win = document.createElement('dialog');
    win.className = 'rw-win';
    win.setAttribute('aria-labelledby', 'rwTitle');
    win.innerHTML = '<header><span class="rw-ic" aria-hidden="true"></span><div class="rw-win-h"><h2 id="rwTitle" tabindex="-1"></h2><p></p></div>'
        + '<span class="rw-badge"></span><button type="button" class="rw-x" data-rw-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>'
        + '<div class="rw-win-b"></div><footer></footer>';
    document.body.appendChild(win);
    var body = win.querySelector('.rw-win-b');
    var foot = win.querySelector('footer');
    var title = win.querySelector('h2');
    var badge = win.querySelector('.rw-badge');

    var step = '';        // the step in the window
    var opener = null;    // the link that opened it
    var sending = false;
    var request = 0;      // only the last answer counts
    var drafts = null;

    var card = function (key) { return grid.querySelector('[data-rw-card="' + key + '"]'); };
    var stepUrl = function (key) { return 'crad/step.php?do=' + encodeURIComponent(key) + '&view=window'; };
    var forms = function (root) { return Array.prototype.slice.call((root || body).querySelectorAll('form')); };

    /** A piece of a page from the portal, or an error. Signed out: go to the login page. */
    var ask = function (url, options) {
        return fetch(url, Object.assign({ credentials: 'same-origin' }, options)).then(function (r) {
            if (r.status === 401) {
                window.location.href = 'login.php';
                return new Promise(function () {});
            }
            if (!r.ok || !r.headers.get('X-Portal-Window')) { throw new Error('HTTP ' + r.status); }
            return r.text();
        }).then(function (html) {
            var t = document.createElement('template');
            t.innerHTML = html;
            return t.content;
        });
    };

    /* ------------------------------------------------------------ what the student typed */
    var fields = function (form) {
        return Array.prototype.filter.call(form.elements, function (f) { return f.name && !/^(hidden|submit|button)$/.test(f.type); });
    };
    var valueOf = function (f) {
        return /^(radio|checkbox)$/.test(f.type) ? f.checked : f.type === 'file' ? Array.prototype.map.call(f.files, function (x) { return x.name + x.size; }).join() : f.value;
    };
    var snapshot = function (form) { return JSON.stringify(fields(form).map(valueOf)); };
    var changed = function (form) { return form.rwStart !== undefined && snapshot(form) !== form.rwStart; };
    var dirty = function () { return forms().some(changed); };
    /** The same form in a fresh copy of the step: what it sends besides the typed fields tells them apart. */
    var formId = function (form) {
        return form.rwId || Array.prototype.filter.call(form.elements, function (f) { return f.name && /^(hidden|submit)$/.test(f.type) && !/^(csrf|submission_token)$/.test(f.name); })
            .map(function (f) { return (f.type === 'submit' ? 'button:' : '') + f.name + '=' + f.value; }).join('&');
    };
    var twin = function (form, root) { return forms(root).filter(function (f) { return formId(f) === formId(form); })[0]; };

    var confirmClose = function () {
        return new Promise(function (resolve) {
            var box = document.createElement('dialog');
            box.className = 'rw-ask';
            box.setAttribute('role', 'alertdialog');
            box.setAttribute('aria-labelledby', 'rwAsk');
            box.innerHTML = '<h2 id="rwAsk">Close without sending?</h2><p>What you typed and the file you chose here will be lost.</p>'
                + '<div><button type="button" class="btn btn-soft" value="stay">Keep editing</button><button type="button" class="btn btn-danger" value="leave">Close without sending</button></div>';
            var answer = false;
            box.addEventListener('click', function (e) {
                if (e.target.value) { answer = e.target.value === 'leave'; box.close(); }
            });
            box.addEventListener('close', function () { box.remove(); resolve(answer); });
            document.body.appendChild(box);
            box.showModal();
        });
    };
    /** True when the step in the window may go away. */
    var mayLeave = function () {
        if (sending) { return Promise.resolve(false); }
        if (!dirty()) { return Promise.resolve(true); }
        return confirmClose().then(function (ok) {
            if (ok && drafts) { drafts.clear(); }
            return ok;
        });
    };

    /* ------------------------------------------------------------ showing a step */
    var setBadge = function (state, text) {
        badge.className = 'rw-badge is-' + state;
        badge.innerHTML = '';
        var icon = grid.querySelector('.rw-badge.is-' + state + ' svg') || grid.querySelector('.rw-ft .rw-st.is-' + state + ' svg');
        if (icon) { badge.appendChild(icon.cloneNode(true)); }
        badge.appendChild(document.createElement('span')).textContent = text;
        badge.hidden = !text;
    };
    var setHead = function (key) {
        var c = card(key);
        win.className = 'rw-win ' + (c.className.match(/sp-qa-\w+/) || [''])[0] + (DRAWER.indexOf(key) >= 0 ? ' is-drawer' : SMALL.indexOf(key) >= 0 ? ' is-small' : '');
        win.querySelector('.rw-ic').innerHTML = c.querySelector('.rw-ic').innerHTML;
        title.textContent = c.querySelector('h2').textContent;
        win.querySelector('header p').textContent = '';
        setBadge(c.getAttribute('data-state'), c.getAttribute('data-status'));
    };
    var closeButton = function (label) {
        foot.innerHTML = '<button type="button" class="btn btn-soft" data-rw-close>' + label + '</button>';
    };

    /** Put a loaded step in the window. */
    var show = function (content) {
        var part = content.querySelector('.rw-part');
        body.innerHTML = '';
        body.appendChild(content);
        body.scrollTop = 0;
        title.textContent = part.getAttribute('data-title');
        win.querySelector('header p').textContent = part.getAttribute('data-sub');
        setBadge(part.getAttribute('data-state'), part.getAttribute('data-status'));

        forms().forEach(function (f) { f.rwId = formId(f); }); // before its buttons move
        // A step with one form keeps its buttons in sight, at the bottom of the window.
        var rows = body.querySelectorAll('.sp-form-actions');
        closeButton('Close');
        if (rows.length === 1) {
            var form = rows[0].closest('form');
            form.id = 'rwForm';
            rows[0].querySelectorAll('button').forEach(function (b) { b.setAttribute('form', 'rwForm'); });
            if (!rows[0].querySelector('a')) { foot.firstChild.textContent = 'Cancel'; } else { foot.innerHTML = ''; }
            while (rows[0].firstChild) { foot.appendChild(rows[0].firstChild); }
            rows[0].remove();
        }
        window.portalStepForms(body);
        forms().forEach(function (f) { f.rwStart = snapshot(f); });
        drafts = window.portalDrafts ? window.portalDrafts(body, 'crad/step.php?do=' + step, function () { load(step); }) : null;
        // What is short enough to scroll by keyboard has no control of its own to focus.
        body.tabIndex = body.scrollHeight > body.clientHeight && !body.querySelector('a, button, input, select, textarea') ? 0 : -1;
        var flash = body.querySelector('[data-sp-flash]');
        if (flash) { say(flash); }
    };
    var say = function (alert) {
        alert.setAttribute('role', alert.getAttribute('data-sp-flash') === 'success' ? 'status' : 'alert');
        alert.tabIndex = -1;
        body.scrollTop = 0;
        alert.focus();
    };
    var fail = function (text) {
        var old = body.querySelector('[data-sp-flash]');
        if (old) { old.remove(); }
        var alert = document.createElement('div');
        alert.className = 'alert alert-danger';
        alert.setAttribute('data-sp-flash', 'danger');
        alert.textContent = text;
        (body.querySelector('.rw-part') || body).prepend(alert);
        say(alert);
    };

    var load = function (key) {
        var mine = ++request;
        step = key;
        drafts = null;
        setHead(key);
        body.innerHTML = '<div class="rw-wait" role="status"><span class="visually-hidden">Loading</span><i></i><i></i><i></i><i></i></div>';
        closeButton('Close');
        title.focus();
        return ask(stepUrl(key)).then(function (content) {
            if (mine === request) { show(content); }
        }).catch(function () {
            if (mine !== request) { return; }
            body.innerHTML = '';
            fail('This step could not be loaded. Check your connection, then try again.');
            foot.insertAdjacentHTML('beforeend', '<button type="button" class="btn btn-primary" data-rw-retry>Try again</button>');
        });
    };

    /* ------------------------------------------------------------ open and close */
    var open = function (key, link) {
        opener = link;
        var gap = window.innerWidth - document.documentElement.clientWidth;
        document.documentElement.style.setProperty('--rw-gap', gap + 'px'); // no jump when the scroll bar goes away
        document.documentElement.classList.add('rw-lock');
        win.showModal();
        // The Back button closes the window instead of leaving the page (phones).
        if (!(history.state && history.state.rw)) { history.pushState({ rw: 1 }, ''); }
        load(key);
    };
    var finish = function () {
        win.classList.remove('is-out');
        win.close();
        document.documentElement.classList.remove('rw-lock');
        body.innerHTML = '';
        foot.innerHTML = '';
        var c = card(step);
        var back = opener && opener.isConnected && opener.getClientRects().length ? opener : c && c.querySelector('h2 a');
        if (back) { back.focus({ preventScroll: true }); }
        step = '';
    };
    var close = function () {
        request++;
        if (history.state && history.state.rw) { history.back(); }
        if (calm.matches) { finish(); return; }
        win.classList.add('is-out');
        setTimeout(finish, 170);
    };
    var tryClose = function () {
        if (win.classList.contains('is-out')) { return; }
        mayLeave().then(function (ok) { if (ok) { close(); } });
    };
    if (history.state && history.state.rw) { history.replaceState(null, ''); } // reloaded with a window open
    window.addEventListener('popstate', function () {
        if (!win.open || win.classList.contains('is-out')) { return; }
        if (!sending && !dirty()) { close(); return; }
        history.pushState({ rw: 1 }, '');
        tryClose();
    });

    win.addEventListener('cancel', function (e) {
        if (e.target !== win) { return; }
        e.preventDefault();
        tryClose();
    });
    // Outside the window: press and release there, so selecting text past the edge does not close it.
    var pressed = null;
    win.addEventListener('pointerdown', function (e) { pressed = e.target; });
    win.addEventListener('click', function (e) {
        if (e.target === win && pressed === win) { tryClose(); return; }
        if (e.target.closest('[data-rw-close]')) { tryClose(); return; }
        if (e.target.closest('[data-rw-retry]')) { load(step); }
    });

    // Every link to a step or, from inside the window, back to My Research.
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target) { return; }
        var href = a.getAttribute('href');
        var key = (href.match(/^crad\/step\.php\?do=([a-z]+)/) || [])[1];
        if (key && card(key)) {
            e.preventDefault();
            if (!win.open) { open(key, a); return; }
            mayLeave().then(function (ok) { if (ok) { load(key); } });
        } else if (href === 'crad/index.php' && win.contains(a)) {
            e.preventDefault();
            tryClose();
        }
    });

    /* ------------------------------------------------------------ checks before sending */
    var unmark = function (f) {
        var note = f.rwError;
        if (note) { note.remove(); f.rwError = null; f.removeAttribute('aria-invalid'); f.removeAttribute('aria-describedby'); }
    };
    var firstBad = null;
    body.addEventListener('invalid', function (e) {
        var f = e.target;
        e.preventDefault();
        unmark(f);
        if (!f.validity.customError) { // a file that is too big already says so
            var note = document.createElement('div');
            note.className = 'rw-err';
            note.id = 'rwErr' + (f.id || f.name).replace(/\W/g, '');
            note.textContent = f.type === 'file' ? 'Choose a file first.' : f.validity.valueMissing ? 'Fill this in first.' : f.validationMessage;
            f.insertAdjacentElement('afterend', note);
            f.rwError = note;
            f.setAttribute('aria-invalid', 'true');
            f.setAttribute('aria-describedby', note.id);
        }
        if (!firstBad) {
            firstBad = f;
            setTimeout(function () {
                firstBad.focus();
                (firstBad.type === 'file' && firstBad.previousElementSibling || firstBad).scrollIntoView({ block: 'center' });
                firstBad = null;
            });
        }
    }, true);
    ['input', 'change'].forEach(function (ev) { body.addEventListener(ev, function (e) { unmark(e.target); }); });

    /* ------------------------------------------------------------ sending */
    var lock = function (on, button) {
        sending = on;
        win.setAttribute('aria-busy', on ? 'true' : 'false');
        win.querySelectorAll('button').forEach(function (b) {
            if (on) { b.rwOff = b.disabled; b.disabled = true; } else { b.disabled = !!b.rwOff; }
        });
        if (!button) { return; }
        if (on) {
            button.rwLabel = button.innerHTML;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Sending…';
        } else {
            button.innerHTML = button.rwLabel;
        }
    };
    win.addEventListener('submit', function (e) {
        var form = e.target;
        e.preventDefault();
        if (sending) { return; }
        var button = e.submitter;
        var others = forms().filter(function (f) { return f !== form && changed(f); });
        // The defense application is sent with the details as they were last saved.
        if (/(^|&)action=submit(&|$)/.test(formId(form)) && others.length) {
            fail('Save your changes first. You changed something above that is not saved yet.');
            return;
        }
        var data = new FormData(form);
        if (button && button.name) { data.append(button.name, button.value); }
        lock(true, button);
        ask(form.getAttribute('action'), { method: 'POST', body: data }).then(function (content) {
            var flash = content.querySelector('[data-sp-flash]');
            var ok = !!flash && flash.getAttribute('data-sp-flash') === 'success';
            var same = twin(form, content);
            lock(false, button);
            if (!ok && same) {
                // Not sent: keep what was typed and the chosen file, take the fresh hidden fields.
                ['csrf', 'submission_token'].forEach(function (n) {
                    var now = form.querySelector('[name="' + n + '"]');
                    var next = same.querySelector('[name="' + n + '"]');
                    if (now && next) { now.value = next.value; }
                });
                fail(flash ? flash.textContent : 'That could not be sent right now. Please try again.');
                return;
            }
            if (ok && drafts) { drafts.clear(); }
            show(content);
            // Another form of this step that was being filled in stays as it was.
            others.forEach(function (old) {
                var now = twin(old, body);
                var was = fields(old);
                if (!now) { return; }
                fields(now).forEach(function (f, i) {
                    if (!was[i] || was[i].name !== f.name) { return; }
                    if (f.type === 'file') { f.files = was[i].files; } else if (/^(radio|checkbox)$/.test(f.type)) { f.checked = was[i].checked; } else { f.value = was[i].value; }
                    f.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
            refresh();
        }).catch(function () {
            lock(false, button);
            fail('That could not be sent. Check your connection, then try again. What you typed is still here.');
        });
    });

    /* ------------------------------------------------------------ the cards */
    var refresh = function () {
        return ask('crad/index.php?view=cards').then(function (content) {
            var band = document.querySelector('.sp-page-head [data-rw-band]');
            var newBand = content.querySelector('[data-rw-band]');
            if (band && band.innerHTML !== newBand.innerHTML) { band.innerHTML = newBand.innerHTML; }
            content.querySelectorAll('[data-rw-card]').forEach(function (fresh) {
                var old = card(fresh.getAttribute('data-rw-card'));
                if (!old || old.outerHTML === fresh.outerHTML) { return; }
                var focused = old.contains(document.activeElement);
                old.replaceWith(fresh);
                if (focused) { fresh.querySelector('h2 a').focus({ preventScroll: true }); }
            });
        }).catch(function () { /* the cards keep what they show */ });
    };
    refresh();
})();
