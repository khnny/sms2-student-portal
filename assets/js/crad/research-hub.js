/* CRAD Research Hub: flexible card layout, and step details and step forms in a pop-up on the same page. */
(function () {
    // Masonry: each card keeps its own content height. In step order, a card goes
    // under the shortest column, so cards pack with the same small gap everywhere.
    // Landscape cards (.rh-wide) span two columns; a later card may fill a gap they leave.
    var grid = document.querySelector('[data-rh-masonry]');
    if (grid) {
        var cards = Array.prototype.slice.call(grid.children).filter(function (el) { return el.classList.contains('rh-card'); });
        var layout = function () {
            var cols = getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length || 1;
            grid.classList.remove('rh-masonry');
            cards.forEach(function (c) { c.style.gridColumn = ''; c.style.gridRow = ''; });
            if (cols < 2) return; // one column: plain stack in step order
            var gap = parseFloat(getComputedStyle(grid).columnGap) || 12;
            cards.forEach(function (c) { if (c.classList.contains('rh-wide')) c.style.gridColumn = 'span ' + Math.min(2, cols); });
            var heights = cards.map(function (c) { return c.getBoundingClientRect().height; });
            grid.classList.add('rh-masonry');
            var tops = [];
            var holes = []; // free space left above a landscape card: {col, top, rows}
            for (var k = 0; k < cols; k++) tops.push(1);
            cards.forEach(function (c, n) {
                var span = c.classList.contains('rh-wide') ? Math.min(2, cols) : 1;
                var rows = Math.ceil(heights[n] + gap);
                var col = 0, start = 0;
                if (span === 1) {
                    // Shortest column, unless the card fits in a gap left higher up.
                    for (var j = 1; j < cols; j++) if (tops[j] < tops[col]) col = j;
                    start = tops[col];
                    for (var h = 0; h < holes.length; h++) {
                        if (holes[h].rows >= rows && holes[h].top < start) {
                            col = holes[h].col; start = holes[h].top;
                            holes[h].top += rows; holes[h].rows -= rows;
                            c.style.gridColumn = String(col + 1);
                            c.style.gridRow = start + ' / span ' + rows;
                            return;
                        }
                    }
                } else {
                    // A landscape card spans two columns: pick the pair that wastes the least space.
                    var score = Infinity;
                    for (var p = 0; p + span <= cols; p++) {
                        var seg = tops.slice(p, p + span);
                        var top = Math.max.apply(null, seg);
                        var waste = seg.reduce(function (a, t) { return a + (top - t); }, 0);
                        if (top + waste < score) { score = top + waste; col = p; start = top; }
                    }
                    for (var w = col; w < col + span; w++) {
                        if (start - tops[w] > gap * 3) holes.push({ col: w, top: tops[w], rows: start - tops[w] });
                    }
                }
                c.style.gridColumn = (col + 1) + ' / span ' + span;
                c.style.gridRow = start + ' / span ' + rows;
                for (var q = col; q < col + span; q++) tops[q] = start + rows;
            });
        };
        var timer = null;
        var queue = function () { clearTimeout(timer); timer = setTimeout(layout, 60); };
        layout();
        window.addEventListener('resize', queue);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(layout);
        window.addEventListener('load', layout);
    }

    var hub = document.getElementById('researchHub');
    var modal = document.getElementById('rhModal');
    if (!hub || !modal) return;
    var body = document.getElementById('rhModalBody');
    var titleEl = document.getElementById('rhModalTitle');
    var noEl = document.getElementById('rhModalNo');
    var popLink = document.getElementById('rhModalPop');
    var usedFrame = false;
    var lastFocus = null;

    // Styles put into the page shown inside the pop-up so only its content shows.
    var EMBED_CSS = [
        '.sms-navbar,.sms-sidebar,.sms-footer,.breadcrumb,nav[aria-label="breadcrumb"],.module-page-banner,.sms-page-header,.sidebar-backdrop{display:none!important}',
        'body{padding-top:0!important;background:transparent!important}',
        '.sms-wrapper,.sms-content{margin:0!important;padding:0!important;min-height:0!important}',
        '.sms-main{padding:12px 16px 24px!important;margin:0!important;max-width:none!important}'
    ].join('\n');

    function embed(frame) {
        try {
            var doc = frame.contentDocument;
            if (!doc || !doc.head) return;
            if (!doc.getElementById('rhEmbedCss')) {
                var st = doc.createElement('style');
                st.id = 'rhEmbedCss';
                st.textContent = EMBED_CSS;
                doc.head.appendChild(st);
            }
            doc.documentElement.classList.add('sms-embed');
            // Links that leave the page open in the full window instead of the pop-up.
            doc.querySelectorAll('a[target="_blank"]').forEach(function (a) { a.rel = 'noopener'; });
        } catch (e) { /* other origin: show as is */ }
    }

    function open(kind, opts) {
        lastFocus = document.activeElement;
        titleEl.textContent = opts.title || '';
        noEl.textContent = opts.no || '';
        noEl.hidden = !opts.no;
        body.innerHTML = '';
        modal.classList.toggle('rh-modal--frame', kind === 'frame');
        if (kind === 'frame') {
            usedFrame = true;
            popLink.hidden = false;
            popLink.href = opts.src;
            var loading = document.createElement('div');
            loading.className = 'rh-modal-loading';
            loading.textContent = 'Loading…';
            var frame = document.createElement('iframe');
            frame.className = 'rh-frame';
            frame.title = opts.title || 'Step';
            frame.style.visibility = 'hidden';
            frame.addEventListener('load', function () {
                embed(frame);
                loading.remove();
                frame.style.visibility = '';
            });
            frame.src = opts.src;
            body.appendChild(loading);
            body.appendChild(frame);
        } else {
            popLink.hidden = true;
            body.appendChild(opts.content);
        }
        modal.hidden = false;
        document.body.classList.add('rh-modal-open');
        modal.querySelector('.rh-modal-x').focus();
    }

    function close() {
        modal.hidden = true;
        body.innerHTML = '';
        document.body.classList.remove('rh-modal-open');
        if (usedFrame) {
            // Something may have been uploaded or submitted: refresh the statuses.
            window.location.reload();
            return;
        }
        if (lastFocus) lastFocus.focus();
    }

    hub.addEventListener('click', function (ev) {
        var link = ev.target.closest('[data-rh-href]');
        if (link) {
            ev.preventDefault();
            window.location.href = link.getAttribute('data-rh-href');
            return;
        }
        var btn = ev.target.closest('[data-rh-open]');
        if (btn) {
            ev.preventDefault();
            if (btn.getAttribute('data-rh-open') === 'frame') {
                open('frame', {
                    src: btn.getAttribute('data-rh-src'),
                    title: btn.getAttribute('data-rh-title'),
                    no: btn.getAttribute('data-rh-no')
                });
            } else {
                var card = document.getElementById('rh-step-' + btn.getAttribute('data-rh-step'));
                var tpl = card && card.querySelector('template.rh-details-tpl');
                if (!tpl) return;
                var wrap = document.createElement('div');
                wrap.className = 'rh-details';
                wrap.appendChild(tpl.content.cloneNode(true));
                var head = card.querySelector('h3');
                open('details', { title: head ? head.textContent : 'Details', content: wrap });
            }
            return;
        }
        if (ev.target.closest('[data-rh-close]')) {
            close();
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !modal.hidden) close();
    });

    // Open a step straight from a link such as research-workspace.php#open=chapters
    var m = /open=([a-z]+)/.exec(window.location.hash || '');
    if (m) {
        var card = document.getElementById('rh-step-' + m[1]);
        var act = card && (card.querySelector('[data-rh-open="frame"]') || card.querySelector('[data-rh-href]') || card.querySelector('[data-rh-open="details"]'));
        if (act) act.click();
    }
})();
