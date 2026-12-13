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

        root.querySelectorAll('[data-tab]').forEach((el) => {
            if (!this.canViewTab(el.dataset.tab)) {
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