// resources/js/components/permission-manager.js

const APP_URL = document
    .querySelector('meta[name="app-url"]')
    ?.getAttribute('content')
    ?.replace(/\/$/, '') || '';

const permissionManager = {
    tabs: new Set(),
    perms: {},
    loaded: false,
    _promise: null,

    load() {
        if (this._promise) return this._promise;

        this._promise = fetch(`${APP_URL}/api/auth/permissions`, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        })
            .then((r) => {
                if (!r.ok) throw new Error(`HTTP ${r.status}`);
                return r.json();
            })
            .then((data) => {
                this.tabs  = new Set(data.allowed_tabs || []);
                this.perms = data.permissions || {};
                this.loaded = true;
                this.apply();
                return data;
            })
            .catch((err) => {
                console.error('[permissionManager] failed to load permissions', err);
                this.loaded = true;
                return null;
            });

        return this._promise;
    },

    canViewTab(tab) {
        return this.tabs.has(tab);
    },

    can(key) {
        return this.perms[key] === true;
    },

    /**
     * Hide/disable elements based on data-perm and data-tab attributes.
     * Safe to call anytime — reads current perms.
     */
    apply(root = document) {
        // If permissions aren't loaded yet, do nothing (don't hide buttons)
        if (!this.loaded) return;

        // ✅ Handle explicit [data-perm] elements
        root.querySelectorAll('[data-perm]').forEach((el) => {
            const ok = this.can(el.dataset.perm);
            if (!ok) {
                el.hidden = true;
                el.disabled = true;
                el.classList.add('perm-hidden');
            } else {
                el.hidden = false;
                el.disabled = false;
                el.classList.remove('perm-hidden');
            }
        });

        // ✅ Handle [data-tab] elements — but SKIP sub-tabs
        root.querySelectorAll('[data-tab]').forEach((el) => {
            // Skip elements explicitly marked as sub-tabs (e.g., Import/Export buttons)
            if (el.hasAttribute('data-subtab')) return;

            // Skip elements that only have data-perm (not a main nav tab)
            if (el.hasAttribute('data-perm')) return;

            const tabName = el.dataset.tab;

            // Only touch elements whose data-tab looks like a top-level tab.
            // If this element is inside a sub-tab container, leave it alone.
            if (el.closest('[data-subtab-container]')) return;

            const ok = this.canViewTab(tabName);
            if (!ok) {
                el.hidden = true;
                el.classList.add('perm-hidden');
            } else {
                el.hidden = false;
                el.classList.remove('perm-hidden');
            }
        });
    },
};

permissionManager.load();

// Expose to window for debugging and external scripts
window.permissionManager = permissionManager;
window.permissionReady = permissionManager._promise;

export default permissionManager;