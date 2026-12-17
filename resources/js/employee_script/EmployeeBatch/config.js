const APP_URL = (
    document
        .querySelector('meta[name="app-url"]')
        ?.getAttribute('content') || ''
).replace(/\/+$/, '');

export const API = {
    clients:        `${APP_URL}/api/employee-batch/clients`,
    employees:      `${APP_URL}/api/employee-batch/employees`,
    review:         `${APP_URL}/api/employee-batch/review`,
    export:         `${APP_URL}/api/employee-batch/export`,
    import:         `${APP_URL}/api/employee-batch/import`,
    importTemplate: `${APP_URL}/api/employee-batch/import/template`,
};