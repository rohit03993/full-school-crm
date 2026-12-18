import { initPwaInstall } from './pwa-install';
import { initPwaPush } from './pwa-push';

function initGlobalSearchShortcut() {
    if (window.__crmSearchShortcutBound) {
        return;
    }

    window.__crmSearchShortcutBound = true;

    document.addEventListener('keydown', (event) => {
        const key = (event.key || '').toLowerCase();
        const isCmdK = (event.metaKey || event.ctrlKey) && key === 'k';

        if (!isCmdK) {
            return;
        }

        const searchInput = document.querySelector('.fi-global-search input[type="search"], .fi-global-search input');

        if (!searchInput) {
            return;
        }

        event.preventDefault();
        searchInput.focus();
        searchInput.select();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initPwaInstall();
    initGlobalSearchShortcut();
    window.setTimeout(() => initPwaPush(), 2500);
});
