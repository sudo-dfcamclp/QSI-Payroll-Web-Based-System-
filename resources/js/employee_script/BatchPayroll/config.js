const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content ?? '';
const base = meta('app-url').replace(/\/$/, '');

export const CSRF = meta('csrf-token');

export const url = (path, params) =>
    base + path + (params ? '?' + new URLSearchParams(params) : '');

// Ang clients at cutoffs ay existing routes ng normal payroll.
export const ENDPOINTS = {
    clients: '/api/employee-payroll/clients',
    cutoffs: '/api/employee-payroll/cutoffs',
    employees: '/api/batch-payroll/employees',
    template: '/api/batch-payroll/template',
    upload: '/api/batch-payroll/upload',
    compute: '/api/batch-payroll/compute',
    save: '/api/batch-payroll/save',
};

export const PAGE_SIZE = 25;
export const COMPUTE_CHUNK = 50;
export const SAVE_CHUNK = 25;