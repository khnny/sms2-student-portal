/*
 * BCP sign-in pages. The SAME file is kept in SMS 2 / CRAD and in the Student Portal (see assets/css/bcp-auth.css).
 *  - A button with data-loading="Checking code..." shows that text and a spinner while its form is being sent.
 *  - An input with data-otp-boxes is shown as six boxes. Without JavaScript it stays one plain field.
 */
(function () {
    'use strict';

    // Busy button. Runs last, so a form that another script stopped (an empty field) never looks busy.
    window.addEventListener('submit', function (ev) {
        if (ev.defaultPrevented) return;
        var form = ev.target;
        if (form.dataset.sending === '1') { ev.preventDefault(); return; } // second click
        var btn = form.querySelector('button[data-loading]');
        if (!btn) return;
        form.dataset.sending = '1';
        btn.dataset.idle = btn.textContent;
        btn.textContent = btn.dataset.loading;
        btn.classList.add('is-loading');
    });
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) return; // came back with the Back button
        document.querySelectorAll('form[data-sending]').forEach(function (form) {
            var btn = form.querySelector('button[data-loading]');
            delete form.dataset.sending;
            if (btn) { btn.textContent = btn.dataset.idle; btn.classList.remove('is-loading'); btn.disabled = false; }
        });
    });

    function boxes(input) {
        var size = 6, wrap = document.createElement('div'), list = [];
        wrap.className = 'bcp-otp';
        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', 'Verification code');

        function sync() {
            input.value = list.map(function (b) { b.classList.toggle('is-filled', b.value !== ''); return b.value; }).join('');
        }
        function go(i) { var b = list[Math.max(0, Math.min(i, size - 1))]; b.focus(); b.select(); }
        function fill(text, from) {
            var digits = String(text).replace(/\D/g, '').slice(0, size - from).split('');
            digits.forEach(function (d, i) { list[from + i].value = d; });
            sync();
            go(from + digits.length);
        }

        for (var i = 0; i < size; i++) (function (i) {
            var box = document.createElement('input');
            box.type = 'text';
            box.className = 'bcp-otp__digit';
            box.id = input.id + '_' + i;
            box.inputMode = 'numeric';
            box.autocomplete = i === 0 ? 'one-time-code' : 'off';
            box.setAttribute('aria-label', 'Digit ' + (i + 1));
            box.addEventListener('input', function () {
                var d = box.value.replace(/\D/g, '');
                box.value = '';
                if (d === '') { sync(); return; }
                fill(d, d.length >= size ? 0 : i);
            });
            box.addEventListener('keydown', function (ev) {
                if (ev.key === 'Backspace' && box.value === '' && i > 0) { list[i - 1].value = ''; sync(); go(i - 1); ev.preventDefault(); }
                else if (ev.key === 'ArrowLeft') { go(i - 1); ev.preventDefault(); }
                else if (ev.key === 'ArrowRight') { go(i + 1); ev.preventDefault(); }
            });
            box.addEventListener('paste', function (ev) {
                ev.preventDefault();
                fill((ev.clipboardData || window.clipboardData).getData('text') || '', 0);
            });
            box.addEventListener('focus', function () { box.select(); });
            list.push(box);
            wrap.appendChild(box);
        })(i);

        input.type = 'hidden';
        input.required = false;
        input.parentNode.insertBefore(wrap, input);
        var label = document.querySelector('label[for="' + input.id + '"]');
        if (label) label.htmlFor = list[0].id;
        if (input.form) input.form.addEventListener('submit', function (ev) {
            sync();
            if (input.value.length === size) return;
            ev.preventDefault();
            list.forEach(function (b) { b.classList.toggle('is-invalid', b.value === ''); });
            go(input.value.length);
        });
        list[0].focus();
    }

    function start() { document.querySelectorAll('input[data-otp-boxes]').forEach(boxes); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
