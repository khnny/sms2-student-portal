/* Announcement Bulletin: filter the earlier announcements by kind, and open the one a link points to (#ann-12). */
(function () {
    var bar = document.querySelector('[data-sp-filter]');
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-sp-kind]'));
    var none = document.querySelector('[data-sp-filter-none]');
    var show = function (kind) {
        var shown = 0;
        items.forEach(function (item) {
            item.hidden = kind !== '' && item.getAttribute('data-sp-kind') !== kind;
            if (!item.hidden) { shown++; }
        });
        if (none) { none.hidden = shown > 0; }
        if (bar) {
            bar.querySelectorAll('button').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-sp-filter-by') === kind ? 'true' : 'false');
            });
        }
    };
    if (bar) {
        bar.hidden = false;
        bar.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-sp-filter-by]');
            if (b) { show(b.getAttribute('data-sp-filter-by')); }
        });
    }
    var openTarget = function () {
        var item = /^#ann-\d+$/.test(location.hash) ? document.getElementById(location.hash.slice(1)) : null;
        if (!item || item.tagName !== 'DETAILS') { return; }
        show('');
        items.forEach(function (other) { other.open = other === item; });
        item.scrollIntoView({ block: 'center' });
    };
    window.addEventListener('hashchange', openTarget);
    openTarget();
})();
