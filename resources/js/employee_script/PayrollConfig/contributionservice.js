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

export const contributionService = {
    fetchTable(type) {
        return request(`/api/payroll/configuration/${type}`);
    },
    saveRow(type, payload) {
        return request(`/api/payroll/configuration/${type}`, {
            method: 'POST',
            body: JSON.stringify(payload),
        });
    },
    updateRow(type, id, payload) {
        return request(`/api/payroll/configuration/${type}/${id}`, {
            method: 'PUT',
            body: JSON.stringify(payload),
        });
    },
    deleteRow(type, id) {
        return request(`/api/payroll/configuration/${type}/${id}`, { method: 'DELETE' });
    },
    compute(type, salary) {
        return request(`/api/payroll/configuration/${type}/compute`, {
            method: 'POST',
            body: JSON.stringify({ salary }),
        });
    },
};