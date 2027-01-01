(function () {
    'use strict';

    // 1. Live PayMongo Checkout Status Poller & MM:SS Expiry Countdown Pill
    //    - Non-overlapping (`inFlight` guard)
    //    - One-shot expiry handling + bounded slow retries after 00:00
    //    - Rate-limit (HTTP 429) aware pause/backoff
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
        var inFlight = false;
        var expiryHandled = false;
        var postExpiryPolls = 0;
        var MAX_POST_EXPIRY_POLLS = 4;
        var ACTIVE_POLL_MS = 6000;
        var EXPIRED_POLL_MS = 10000;
        var pollTimer = null;
        var countdownTimer = null;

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

        function stopAll() {
            stopped = true;
            if (pollTimer) {
                window.clearTimeout(pollTimer);
                pollTimer = null;
            }
            if (countdownTimer) {
                window.clearInterval(countdownTimer);
                countdownTimer = null;
            }
        }

        function scheduleNextPoll(delayMs) {
            if (stopped) {
                return;
            }
            if (pollTimer) {
                window.clearTimeout(pollTimer);
            }
            pollTimer = window.setTimeout(function () {
                pollStatus(false);
            }, delayMs);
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
            if (diffSec <= 0 && !expiryHandled) {
                expiryHandled = true;
                if (countdownTimer) {
                    window.clearInterval(countdownTimer);
                    countdownTimer = null;
                }
                setLiveBar('expired', 'QR code expired. Checking final status…');
                if (downloadBtn) {
                    downloadBtn.classList.add('disabled');
                    downloadBtn.setAttribute('aria-disabled', 'true');
                }
                pollStatus(true);
            }
        }

        function pollStatus(forceRefresh) {
            if (stopped || inFlight || !statusUrl) {
                return;
            }
            if (expiryHandled && postExpiryPolls >= MAX_POST_EXPIRY_POLLS) {
                setLiveBar('expired', 'QR code expired. Please cancel and generate a new QR code.');
                stopAll();
                return;
            }
            inFlight = true;
            if (expiryHandled) {
                postExpiryPolls += 1;
            }

            var reqUrl = statusUrl + (forceRefresh ? (statusUrl.indexOf('?') === -1 ? '?force=1' : '&force=1') : '');
            var nextDelay = expiryHandled ? EXPIRED_POLL_MS : ACTIVE_POLL_MS;

            fetch(reqUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            })
                .then(function (r) {
                    if (r.status === 429) {
                        var retryAfter = parseInt(r.headers.get('Retry-After') || '15', 10);
                        nextDelay = Math.max(15000, (isNaN(retryAfter) ? 15 : retryAfter) * 1000);
                        if (!expiryHandled) {
                            setLiveBar('waiting', 'Payments server is busy — retrying status check shortly…');
                        }
                        return null;
                    }
                    return r.json();
                })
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
                        stopAll();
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
                        stopAll();
                        setLiveBar(stLower === 'expired' ? 'expired' : 'failed', 'Payment ' + st + '.');
                        if (pendingPanel) pendingPanel.hidden = true;
                        if (verifiedPanel) verifiedPanel.hidden = true;
                        if (closedPanel) closedPanel.hidden = false;
                        if (closedText) {
                            closedText.textContent = 'This online payment attempt is now ' + st + '. You can start a new checkout anytime from your Statement of Account (SOA).';
                        }
                    } else if (expiryHandled && postExpiryPolls >= MAX_POST_EXPIRY_POLLS) {
                        setLiveBar('expired', 'QR code expired. Please cancel and generate a new QR code.');
                        stopAll();
                    }
                })
                .catch(function () {
                    // Silent transient network retry on next scheduled tick
                })
                .finally(function () {
                    inFlight = false;
                    if (!stopped) {
                        scheduleNextPoll(nextDelay);
                    }
                });
        }

        if (expiresAtIso) {
            updateCountdown();
            if (!expiryHandled) {
                countdownTimer = window.setInterval(updateCountdown, 1000);
            }
        }
        if (!expiryHandled) {
            scheduleNextPoll(ACTIVE_POLL_MS);
        }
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

    // 4. Payment Concerns Modal: toggle optional HelloMoney Reference by category + auto-reopen on validation error
    var concernCatSelect = document.getElementById('pmsConcernCategory');
    var hmRefInput = document.getElementById('pmsHelloMoneyRef');
    var hmRefReqBadge = document.getElementById('pmsHelloMoneyRefReq');
    var hmRefOptBadge = document.getElementById('pmsHelloMoneyRefOpt');
    if (concernCatSelect && hmRefInput) {
        var optionalCategories = [
            'Missing or Invalid Payment Reference',
            'Incorrect Payment Allocation',
            'Other Payment-Related Concerns'
        ];
        function syncConcernRefRequirement() {
            var isOpt = optionalCategories.indexOf(concernCatSelect.value) !== -1;
            hmRefInput.required = !isOpt;
            if (hmRefReqBadge) hmRefReqBadge.hidden = isOpt;
            if (hmRefOptBadge) hmRefOptBadge.hidden = !isOpt;
        }
        concernCatSelect.addEventListener('change', syncConcernRefRequirement);
        syncConcernRefRequirement();
    }

    var reopenModalEl = document.querySelector('[data-pms-reopen-modal="1"]');
    if (reopenModalEl && window.bootstrap && typeof window.bootstrap.Modal === 'function') {
        window.bootstrap.Modal.getOrCreateInstance(reopenModalEl).show();
    }
})();
