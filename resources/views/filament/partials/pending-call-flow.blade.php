<script data-navigate-once>
(function () {
    if (window.__crmPendingCallInit) {
        return;
    }

    window.__crmPendingCallInit = true;

    const STORAGE_KEY = 'pendingCallLog';
    const MAX_AGE_MS = 15 * 60 * 1000;
    let hadHidden = false;
    let hadBlur = false;
    let lastDispatchedAt = 0;
    let fallbackTimer = null;

    function readPending() {
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);

            if (! raw) {
                return null;
            }

            const data = JSON.parse(raw);

            if (! data || typeof data.setAt !== 'number') {
                sessionStorage.removeItem(STORAGE_KEY);

                return null;
            }

            if (Date.now() - data.setAt > MAX_AGE_MS) {
                sessionStorage.removeItem(STORAGE_KEY);

                return null;
            }

            const studentId = parseInt(data.studentId, 10);

            if (Number.isNaN(studentId) || studentId <= 0) {
                sessionStorage.removeItem(STORAGE_KEY);

                return null;
            }

            return { ...data, studentId };
        } catch (error) {
            sessionStorage.removeItem(STORAGE_KEY);

            return null;
        }
    }

    function launchTelUrl(telUrl) {
        try {
            const link = document.createElement('a');
            link.href = telUrl;
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        } catch (error) {
            window.location.href = telUrl;
        }
    }

    function dispatchPending(force) {
        const data = readPending();

        if (! data) {
            return false;
        }

        const now = Date.now();

        if (! force && now - lastDispatchedAt < 800) {
            return false;
        }

        if (typeof Livewire === 'undefined' || typeof Livewire.dispatch !== 'function') {
            return false;
        }

        lastDispatchedAt = now;

        const elapsedMs = Math.max(0, now - data.setAt);
        // Cap at 10 hours. Exact phone-network talk time is not available via tel:.
        const totalSeconds = Math.min(36000, Math.floor(elapsedMs / 1000));
        const durationMinutes = Math.floor(totalSeconds / 60);
        const durationSeconds = totalSeconds % 60;

        Livewire.dispatch('open-pending-call-log', {
            studentId: data.studentId,
            durationMinutes: durationMinutes,
            durationSeconds: durationSeconds,
        });

        return true;
    }

    window.CrmPendingCall = {
        start(studentId, name, phone, telUrl, notConnectedAttempts) {
            if (! telUrl) {
                window.alert('No phone number for this student.');

                return;
            }

            hadHidden = false;
            hadBlur = false;
            lastDispatchedAt = 0;

            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }

            try {
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                    studentId: studentId,
                    name: name || '',
                    phone: phone || '',
                    notConnectedAttempts: parseInt(notConnectedAttempts || 0, 10) || 0,
                    setAt: Date.now(),
                }));
            } catch (error) {}

            launchTelUrl(telUrl);

            // Desktop browsers (and some Android dialer prompts) open a chooser without
            // hiding the tab, so visibilitychange never fires. Open the log popup once
            // focus stays on (or returns to) this page.
            fallbackTimer = setTimeout(function () {
                fallbackTimer = null;

                if (document.visibilityState === 'visible' && ! hadHidden) {
                    window.CrmPendingCall.tryOpen();
                }
            }, 1500);
        },
        tryOpen(force) {
            return dispatchPending(Boolean(force));
        },
        clearPending() {
            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }

            hadHidden = false;
            hadBlur = false;

            try {
                sessionStorage.removeItem(STORAGE_KEY);
            } catch (error) {}
        },
    };

    window.addEventListener('crm-secure-dial-launch', function (event) {
        const raw = event && event.detail ? event.detail : null;
        const payload = Array.isArray(raw) ? raw[0] : raw;

        if (! payload || ! payload.tel_url) {
            return;
        }

        try {
            sessionStorage.setItem('crmCallStartedFor', String(payload.student_id || ''));
            window.dispatchEvent(new CustomEvent('crm-call-started', { detail: String(payload.student_id || '') }));
        } catch (error) {}

        window.CrmPendingCall.start(
            payload.student_id,
            payload.name || '',
            payload.phone_label || 'Hidden',
            payload.tel_url,
            payload.not_connected_attempts || 0,
        );
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            hadHidden = true;

            if (fallbackTimer) {
                clearTimeout(fallbackTimer);
                fallbackTimer = null;
            }

            return;
        }

        if (document.visibilityState === 'visible' && readPending()) {
            hadHidden = false;
            hadBlur = false;
            window.CrmPendingCall.tryOpen();
        }
    });

    window.addEventListener('blur', function () {
        if (readPending()) {
            hadBlur = true;
        }
    });

    window.addEventListener('focus', function () {
        const pending = readPending();

        if (! pending) {
            return;
        }

        if (hadBlur || hadHidden || Date.now() - pending.setAt >= 500) {
            hadBlur = false;
            hadHidden = false;
            window.CrmPendingCall.tryOpen();
        }
    });

    window.addEventListener('pageshow', function () {
        if (readPending()) {
            window.CrmPendingCall.tryOpen();
        }
    });

    document.addEventListener('livewire:initialized', function () {
        if (readPending()) {
            window.CrmPendingCall.tryOpen(true);
        }
    });

    document.addEventListener('livewire:navigated', function () {
        if (readPending()) {
            window.CrmPendingCall.tryOpen(true);
        }
    });
})();
</script>
