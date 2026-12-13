// contributionservice.js
import permissionManager from '../../components/permission-manager.js';

const CSRF_TOKEN = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const APP_URL = () => document.querySelector('meta[name="app-url"]')?.getAttribute('content') || '';

async function request(path, options = {}) {
    // This constructs the correct URL (e.g. http://localhost/QSI-.../public/api/...)
    const url = `${APP_URL()}${path}`;

    const defaults = {
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    };

    const res = await fetch(url, { ...defaults, ...options });
    const text = await res.text();
    let data;
    try { data = text ? JSON.parse(text) : {}; } catch { data = { raw: text }; }

    if (!res.ok) {
        const err = new Error(data.message || `Request failed (${res.status})`);
        err.status = res.status;
        err.data = data;
        throw err;
    }
    return data;
}

const BASE = '/api/payroll/configuration';

export const contributionService = {
    /** GET /api/payroll/configuration/{type} */
    fetchTable(type) {
        return request(`${BASE}/${type}`);
    },

    /** POST /api/payroll/configuration/{type} */
    saveRow(type, payload) {
        // 🆕 Permission guard (defense in depth — modal already checks)
        if (!permissionManager.can('payroll-config.create')) {
            return Promise.reject(new Error('You do not have permission to add payroll configuration.'));
        }
        return request(`${BASE}/${type}`, {
            method: 'POST',
            body: JSON.stringify(payload),
        });
    },

    /** PUT /api/payroll/configuration/{type}/{id} */
    updateRow(type, id, payload) {
        // 🆕 Permission guard
        if (!permissionManager.can('payroll-config.update')) {
            return Promise.reject(new Error('You do not have permission to update payroll configuration.'));
        }
        return request(`${BASE}/${type}/${id}`, {
            method: 'PUT',
            body: JSON.stringify(payload),
        });
    },

    /** DELETE /api/payroll/configuration/{type}/{id} */
    deleteRow(type, id) {
        // 🆕 Permission guard
        if (!permissionManager.can('payroll-config.delete')) {
            return Promise.reject(new Error('You do not have permission to delete payroll configuration.'));
        }
        return request(`${BASE}/${type}/${id}`, { method: 'DELETE' });
    },

    /** POST /api/payroll/configuration/{type}/compute */
    compute(type, salary, asOf = null) {
        // 🆕 Permission guard — compute is a write action (requires update)
        if (!permissionManager.can('payroll-config.update')) {
            return Promise.reject(new Error('You do not have permission to compute payroll configuration.'));
        }
        const body = { salary };
        if (asOf) body.as_of = asOf;
        return request(`${BASE}/${type}/compute`, {
            method: 'POST',
            body: JSON.stringify(body),
        });
    },
};