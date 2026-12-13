const APP_URL = (
    document
        .querySelector('meta[name="app-url"]')
        ?.getAttribute('content') || ''
).replace(/\/+$/, '');

export const API = {
    index: `${APP_URL}/api/deduction-type`,
    store: `${APP_URL}/api/deduction-type`,
};