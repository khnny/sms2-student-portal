/* The parts of a research step form that need a script: file pickers, the chapter being sent, the "Others" field
   and printing. Used by the step page (crad/step.php) and by its window in My Research (research-window.js). */
(function () {
    window.portalStepForms = function (root) {
        root.querySelectorAll('[data-sp-upload]').forEach(function (form) {
            var input = form.querySelector('input[type=file]');
            var name = form.querySelector('[data-file-name]');
            var max = parseInt(form.getAttribute('data-max-mb'), 10) * 1024 * 1024;
            if (!input) { return; }
            var allowed = (input.getAttribute('accept') || '').toLowerCase().split(',').filter(Boolean);
            input.addEventListener('change', function () {
                var f = input.files[0];
                if (name) { name.textContent = f ? f.name : 'No file selected'; }
                var msg = '';
                if (f && allowed.length && !allowed.some(function (ext) { return f.name.toLowerCase().slice(-ext.length) === ext; })) {
                    msg = 'Choose a ' + allowed.join(', ') + ' file.';
                } else if (f && f.size > max) {
                    msg = 'This file is ' + (f.size / 1048576).toFixed(1) + ' MB. The limit is ' + (max / 1048576) + ' MB.' + (root.querySelector('[data-sp-size-guide]') ? ' See "File too big?" on this page to make it smaller.' : '');
                }
                input.setCustomValidity(msg);
                var warn = form.querySelector('[data-sp-too-big]');
                if (!warn) {
                    warn = document.createElement('div');
                    warn.className = 'small text-danger fw-semibold mt-2';
                    warn.setAttribute('data-sp-too-big', '');
                    warn.setAttribute('role', 'alert');
                    input.insertAdjacentElement('afterend', warn);
                }
                warn.textContent = msg;
                warn.hidden = !msg;
            });
            var zone = form.querySelector('label.sp-drop');
            if (zone) {
                ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function (ev) {
                    zone.addEventListener(ev, function (e) {
                        e.preventDefault();
                        zone.classList.toggle('is-over', ev === 'dragenter' || ev === 'dragover');
                        if (ev === 'drop' && e.dataTransfer.files.length) {
                            input.files = e.dataTransfer.files;
                            input.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                });
            }
        });
        root.querySelectorAll('[data-sp-chapter]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked) { root.querySelector('[data-sp-chapter-name]').textContent = radio.getAttribute('data-sp-chapter'); }
            });
        });
        root.querySelectorAll('[data-sp-other]').forEach(function (sel) {
            var other = root.querySelector(sel.getAttribute('data-sp-other'));
            var sync = function () { var on = sel.value.indexOf('Others') === 0; other.hidden = !on; other.required = on; };
            sel.addEventListener('change', sync);
            sync();
        });
        // College payment: one receipt often covers the whole group, so the first number can be copied to everyone.
        root.querySelectorAll('[data-sp-or]').forEach(function (box) {
            var btn = box.querySelector('[data-sp-or-same]');
            var inputs = box.querySelectorAll('input');
            if (!btn || inputs.length < 2) { return; }
            btn.hidden = false;
            btn.addEventListener('click', function () {
                if (!inputs[0].value.trim()) { inputs[0].focus(); return; }
                inputs.forEach(function (input) { input.value = inputs[0].value.trim(); });
            });
        });
        root.querySelectorAll('[data-sp-print]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var frame = root.querySelector('[data-sp-print-frame="' + btn.getAttribute('data-sp-print') + '"]');
                if (frame && frame.contentWindow) { frame.contentWindow.focus(); frame.contentWindow.print(); }
            });
        });
    };

    // On a step page the browser sends the form itself: only show that it is on its way.
    var page = document.querySelector('.sp-main .sp-step-page');
    if (!page) { return; }
    window.portalStepForms(page);
    page.querySelectorAll('[data-sp-upload]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type=submit]');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending…';
        });
    });
})();
