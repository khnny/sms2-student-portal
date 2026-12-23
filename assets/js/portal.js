/* Student Portal shell: clock, dark mode, page search, sidebar groups and phone menu (same behaviour as CRAD). */
(function () {
    var clock = document.querySelector('[data-sp-clock]');
    if (clock) {
        var fmt = new Intl.DateTimeFormat('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true, timeZone: 'Asia/Manila' });
        var tick = function () { clock.textContent = fmt.format(new Date()); };
        tick();
        setInterval(tick, 1000);
    }

    var root = document.documentElement;
    var themeBtn = document.querySelector('[data-sp-theme]');
    var paintTheme = function () {
        if (!themeBtn) return;
        var dark = root.getAttribute('data-theme') === 'dark';
        themeBtn.innerHTML = dark ? '<i class="fa-regular fa-sun"></i>' : '<i class="fa-regular fa-moon"></i>';
        themeBtn.setAttribute('aria-label', dark ? 'Light mode' : 'Dark mode');
    };
    paintTheme();
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            root.setAttribute('data-bs-theme', next);
            try { localStorage.setItem('portal-theme', next); } catch (e) {}
            paintTheme();
        });
    }

    document.querySelectorAll('[data-sp-group]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var li = btn.closest('.sp-group');
            var open = li.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.querySelectorAll('[data-sp-menu]').forEach(function (el) {
        el.addEventListener('click', function () { document.body.classList.toggle('sp-nav-open'); });
    });

    // Page search in the top bar: finds sidebar pages by name (client side only).
    var search = document.querySelector('[data-sp-search]');
    var list = document.getElementById('spSearchList');
    if (search && list) {
        var pages = [];
        document.querySelectorAll('.sp-sidebar a.sp-link').forEach(function (a) {
            var icon = a.querySelector('i');
            pages.push({ href: a.getAttribute('href'), label: a.textContent.trim(), icon: icon ? icon.className : '' });
        });
        var cursor = -1;
        var render = function () {
            var q = search.value.trim().toLowerCase();
            list.innerHTML = '';
            cursor = -1;
            if (!q) { list.hidden = true; return; }
            var hits = pages.filter(function (p) { return p.label.toLowerCase().indexOf(q) !== -1; }).slice(0, 8);
            if (!hits.length) {
                var none = document.createElement('li');
                none.className = 'sp-search-none';
                none.textContent = 'No page matches "' + search.value.trim() + '"';
                list.appendChild(none);
            }
            hits.forEach(function (p) {
                var li = document.createElement('li');
                var a = document.createElement('a');
                a.href = p.href;
                var i = document.createElement('i');
                i.className = p.icon;
                a.appendChild(i);
                a.appendChild(document.createTextNode(p.label));
                li.appendChild(a);
                list.appendChild(li);
            });
            list.hidden = false;
        };
        search.addEventListener('input', render);
        search.addEventListener('keydown', function (ev) {
            var links = list.querySelectorAll('a');
            if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
                if (!links.length) return;
                ev.preventDefault();
                cursor = (cursor + (ev.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
                links.forEach(function (l, n) { l.classList.toggle('is-active', n === cursor); });
            } else if (ev.key === 'Enter' && links.length) {
                ev.preventDefault();
                window.location.href = links[Math.max(0, cursor)].getAttribute('href');
            } else if (ev.key === 'Escape') {
                search.value = '';
                render();
            }
        });
        document.addEventListener('click', function (ev) {
            if (!ev.target.closest('.sp-search')) list.hidden = true;
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) {
                ev.preventDefault();
                search.focus();
            }
        });
    }

    // College payment: one receipt often covers the whole group, so the first number can be copied to everyone.
    document.querySelectorAll('[data-sp-or]').forEach(function (box) {
        var btn = box.querySelector('[data-sp-or-same]');
        var inputs = box.querySelectorAll('input');
        if (!btn || inputs.length < 2) return;
        btn.hidden = false;
        btn.addEventListener('click', function () {
            if (!inputs[0].value.trim()) { inputs[0].focus(); return; }
            inputs.forEach(function (input) { input.value = inputs[0].value.trim(); });
        });
    });
})();
