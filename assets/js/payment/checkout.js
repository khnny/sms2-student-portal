(function () {
    'use strict';

    // 1. Live PayMongo Checkout Status Poller & MM:SS Expiry Countdown Pill
    var poller = document.getElementById('pmsCheckoutPoller');
    if (poller) {
        var statusUrl = poller.getAttribute('data-status-url') || '';
        var receiptBaseUrl = poller.getAttribute('data-receipt-url') || 'payment/receipt.php?type=payment&id=';
        var expiresAtIso = poller.getAttribute('data-expires-at') || '';
        var statusBadge = document.getElementById('pmsCheckoutStatusBadge');
        var countdownEl = document.getElementById('pmsCheckoutCountdown');
        var liveBar = document.getElementById('pmsQrLiveStatus');
        var liveIcon = document.getElementById('pmsQrLiveIcon');
        var liveText = document.getElementById('pmsQrLiveText');
        var downloadBtn = document.getElementById('pmsQrDownloadBtn');
        var verifiedPanel = document.getElementById('pmsCheckoutVerifiedPanel');
        var verifiedReceiptBtn = document.getElementById('pmsCheckoutReceiptLink');
        var pendingPanel = document.getElementById('pmsCheckoutPendingPanel');
        var closedPanel = document.getElementById('pmsCheckoutClosedPanel');
        var closedText = document.getElementById('pmsCheckoutClosedText');
        var stopped = false;

        function setLiveBar(state, message) {
            if (!liveBar || !liveIcon || !liveText) return;
            liveBar.className = 'pms-qr-status pms-qr-status--' + state + ' mb-3';
            var iconMap = {
                waiting: 'fa-solid fa-spinner fa-spin',
                success: 'fa-solid fa-circle-check',
                expired: 'fa-solid fa-clock',
                failed: 'fa-solid fa-circle-xmark'
            };
            liveIcon.className = iconMap[state] || iconMap.waiting;
            liveText.textContent = message;
        }

        function updateCountdown() {
            if (!countdownEl || !expiresAtIso || stopped) {
                return;
            }
            var target = Date.parse(expiresAtIso);
            if (isNaN(target)) {
                return;
            }
            var diffSec = Math.max(0, Math.floor((target - Date.now()) / 1000));
            var mins = Math.floor(diffSec / 60);
            var secs = diffSec % 60;
            countdownEl.textContent = (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
            if (diffSec <= 0) {
                setLiveBar('expired', 'QR code expired. Please cancel and generate a new QR code.');
                if (downloadBtn) {
                    downloadBtn.classList.add('disabled');
                    downloadBtn.setAttribute('aria-disabled', 'true');
                }
                pollStatus();
            }
        }

        function pollStatus() {
            if (stopped || !statusUrl) {
                return;
            }
            fetch(statusUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            })
                .then(function (r) { return r.json(); })
                .then(function (payload) {
                    if (!payload || !payload.ok || !payload.data) {
                        return;
                    }
                    var st = String(payload.data.payment_status || payload.data.status || '');
                    var stLower = st.toLowerCase();
                    if (statusBadge && st !== '') {
                        statusBadge.textContent = st;
                    }
                    if (stLower === 'verified' || stLower === 'paid') {
                        stopped = true;
                        setLiveBar('success', 'Payment verified!');
                        if (pendingPanel) pendingPanel.hidden = true;
                        if (closedPanel) closedPanel.hidden = true;
                        if (verifiedPanel) verifiedPanel.hidden = false;
                        var pid = payload.data.payment_id || '';
                        if (verifiedReceiptBtn && pid) {
                            verifiedReceiptBtn.href = receiptBaseUrl + encodeURIComponent(String(pid));
                            verifiedReceiptBtn.hidden = false;
                        }
                    } else if (stLower === 'expired' || stLower === 'cancelled' || stLower === 'failed') {
                        stopped = true;
                        setLiveBar(stLower === 'expired' ? 'expired' : 'failed', 'Payment ' + st + '.');
                        if (pendingPanel) pendingPanel.hidden = true;
                        if (verifiedPanel) verifiedPanel.hidden = true;
                        if (closedPanel) closedPanel.hidden = false;
                        if (closedText) {
                            closedText.textContent = 'This online payment attempt is now ' + st + '. You can start a new checkout anytime from your Statement of Account (SOA).';
                        }
                    }
                })
                .catch(function () {
                    // Silent transient network retry on next interval
                });
        }

        if (expiresAtIso) {
            updateCountdown();
            window.setInterval(updateCountdown, 1000);
        }
        window.setInterval(pollStatus, 4000);
    }

    // 2. Client-side table/list search helper (History & Concerns)
    var searchInputs = document.querySelectorAll('[data-pms-filter-input]');
    searchInputs.forEach(function (input) {
        var targetSelector = input.getAttribute('data-pms-filter-input');
        if (!targetSelector) return;
        input.addEventListener('input', function () {
            var q = (input.value || '').trim().toLowerCase();
            var rows = document.querySelectorAll(targetSelector);
            rows.forEach(function (row) {
                var hay = (row.getAttribute('data-search') || row.textContent || '').toLowerCase();
                row.hidden = q !== '' && hay.indexOf(q) === -1;
            });
        });
    });

    // 3. Context-Aware Pay Online Modal: auto-fill amount when fee changes + channel fee preview
    var payForms = document.querySelectorAll('[data-pms-pay-form]');
    payForms.forEach(function (form) {
        var feeSelect = form.querySelector('[data-pms-fee-select]');
        var amountInput = form.querySelector('[name="amount"]');
        var feeNote = form.querySelector('[data-pms-fee-preview]');
        var radios = form.querySelectorAll('[name="channel"]');

        function refreshPreview() {
            if (!feeNote) return;
            var checked = form.querySelector('[name="channel"]:checked');
            if (!checked) return;
            var label = checked.getAttribute('data-channel-label') || checked.value.toUpperCase();
            var policy = checked.getAttribute('data-fee-policy') || '';
            var val = amountInput ? amountInput.value : '';
            feeNote.textContent = label + ' selected' + (val ? (' · Amount: ₱' + val) : '') + (policy ? (' · ' + policy) : '');
        }

        if (feeSelect && amountInput) {
            feeSelect.addEventListener('change', function () {
                var opt = feeSelect.options[feeSelect.selectedIndex];
                if (opt && opt.getAttribute('data-amount')) {
                    amountInput.value = opt.getAttribute('data-amount');
                }
                refreshPreview();
            });
        }

        radios.forEach(function (r) { r.addEventListener('change', refreshPreview); });
        if (amountInput) amountInput.addEventListener('input', refreshPreview);
        refreshPreview();
    });
})();
