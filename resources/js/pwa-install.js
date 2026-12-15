/**
 * School CRM — PWA install prompts (mobile banner, menu, footer, admin topbar).
 */

const DISMISS_MS = 14 * 24 * 60 * 60 * 1000;
const BANNER_DELAY_MS = 4000;

let deferredPrompt = null;

function pwaContext() {
    return document.querySelector('meta[name="crm-pwa-context"]')?.content || 'public';
}

function dismissKey() {
    // One dismiss state for the whole institute app (not per admin/portal/public).
    return 'crm_pwa_install_dismissed_until_app';
}

function appName() {
    return document.querySelector('meta[name="crm-pwa-app-name"]')?.content || 'School CRM';
}

function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
}

function isIos() {
    return /iphone|ipad|ipod/i.test(navigator.userAgent);
}

function isPhone() {
    const narrow = window.matchMedia('(max-width: 1023px)').matches;
    const touchScreen = window.matchMedia('(pointer: coarse)').matches;
    const phoneAgent = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

    return narrow && (touchScreen || phoneAgent);
}

function isDismissed() {
    const until = localStorage.getItem(dismissKey());

    return until !== null && Date.now() < Number(until);
}

function dismissInstallPrompt() {
    hideBanner();

    try {
        localStorage.setItem(dismissKey(), String(Date.now() + DISMISS_MS));
    } catch {
        // The box is already hidden. Remembering the choice can fail in a locked browser.
    }
}

function shouldOfferInstallByContext() {
    const context = pwaContext();

    // Any surface of the institute app can offer install.
    return context === 'app' || context === 'public' || context === 'portal' || context === 'admin';
}

function canOfferInstall() {
    return shouldOfferInstallByContext() && ! isStandalone();
}

function canUseNativeInstall() {
    return deferredPrompt !== null;
}

function canUseIosGuide() {
    return isIos() && isPhone();
}

function shouldShowInstallUi() {
    if (! canOfferInstall() || isDismissed()) {
        return false;
    }

    return canUseNativeInstall() || canUseIosGuide();
}

function showInstallTriggers() {
    document.querySelectorAll('[data-crm-pwa-install]').forEach((element) => {
        element.hidden = false;
        element.classList.remove('hidden');
    });
}

function hideInstallTriggers() {
    document.querySelectorAll('[data-crm-pwa-install]').forEach((element) => {
        element.hidden = true;
    });
}

function hideBanner() {
    document.querySelectorAll('.crm-pwa-install-banner').forEach((banner) => {
        banner.hidden = true;
        banner.classList.add('crm-pwa-install-banner--hidden');
    });
}

function showBanner() {
    const banner = document.getElementById('crm-pwa-install-banner');

    if (! banner || ! isPhone() || ! shouldShowInstallUi()) {
        return;
    }

    const title = banner.querySelector('[data-crm-pwa-banner-title]');
    const androidCopy = banner.querySelector('[data-crm-pwa-android-copy]');
    const iosCopy = banner.querySelector('[data-crm-pwa-ios-copy]');

    if (title) {
        title.textContent = `Install ${appName()}`;
    }

    if (isIos()) {
        androidCopy?.classList.add('hidden');
        iosCopy?.classList.remove('hidden');
    } else {
        androidCopy?.classList.remove('hidden');
        iosCopy?.classList.add('hidden');
    }

    banner.hidden = false;
    banner.classList.remove('crm-pwa-install-banner--hidden');
}

function showIosGuide() {
    const modal = document.getElementById('crm-pwa-ios-guide');

    if (! modal) {
        return;
    }

    const title = modal.querySelector('[data-crm-pwa-ios-title]');

    if (title) {
        title.textContent = `Add ${appName()} to Home Screen`;
    }

    modal.hidden = false;
    modal.classList.add('crm-pwa-ios-guide--open');
    document.body.classList.add('crm-pwa-ios-guide-open');
}

function hideIosGuide() {
    const modal = document.getElementById('crm-pwa-ios-guide');

    if (! modal) {
        return;
    }

    modal.hidden = true;
    modal.classList.remove('crm-pwa-ios-guide--open');
    document.body.classList.remove('crm-pwa-ios-guide-open');
}

async function triggerInstall() {
    document.querySelectorAll('details.mobile-nav[open]').forEach((details) => {
        details.removeAttribute('open');
    });

    if (canUseNativeInstall()) {
        deferredPrompt.prompt();

        const choice = await deferredPrompt.userChoice;

        deferredPrompt = null;

        if (choice.outcome === 'accepted') {
            hideBanner();
            hideInstallTriggers();
        }

        return;
    }

    if (canUseIosGuide()) {
        showIosGuide();
    }
}

let controlsBound = false;

function bindInstallControls() {
    if (controlsBound) {
        return;
    }

    controlsBound = true;

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-crm-pwa-install]')) {
            event.preventDefault();
            triggerInstall();

            return;
        }

        if (event.target.closest('[data-crm-pwa-dismiss]')) {
            event.preventDefault();
            dismissInstallPrompt();

            return;
        }

        if (event.target.closest('[data-crm-pwa-ios-close]')) {
            hideIosGuide();
        }
    });

    document.querySelectorAll('[data-crm-pwa-ios-close]').forEach((button) => {
        button.addEventListener('click', () => hideIosGuide());
    });

    document.querySelector('#crm-pwa-ios-guide')?.addEventListener('click', (event) => {
        if (event.target.closest('[data-crm-pwa-ios-close]')) {
            hideIosGuide();
        }
    });
}

function scheduleBanner() {
    if (! isPhone() || ! shouldShowInstallUi()) {
        return;
    }

    window.setTimeout(() => {
        if (shouldShowInstallUi()) {
            showBanner();
        }
    }, BANNER_DELAY_MS);
}

function registerServiceWorker() {
    if (! ('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

function initPwaInstall() {
    // Always register the service worker so offline + install criteria work,
    // even if the install banner is dismissed or already installed.
    registerServiceWorker();

    if (! canOfferInstall()) {
        return;
    }

    bindInstallControls();

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;

        if (shouldShowInstallUi()) {
            showInstallTriggers();
            scheduleBanner();
        }
    });

    if (canUseIosGuide() && ! isDismissed()) {
        showInstallTriggers();
        scheduleBanner();
    }

    document.addEventListener('livewire:navigated', () => {
        if (! isPhone() || isDismissed()) {
            hideBanner();
        }
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        hideBanner();
        hideInstallTriggers();
    });
}

export { initPwaInstall, triggerInstall };
