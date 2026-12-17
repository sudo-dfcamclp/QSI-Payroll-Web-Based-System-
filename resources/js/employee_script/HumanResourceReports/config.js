// resources/js/employee_script/HumanResourceReports/config.js

const APP_URL = document
    .querySelector('meta[name="app-url"]')
    ?.getAttribute('content')
    ?.replace(/\/$/, '') || '';

export const API = {
    // DTR Summary
    dtrOptions:  `${APP_URL}/api/dtr-summary/options`,
    dtrGenerate: `${APP_URL}/api/dtr-summary/generate`,

    // End of Contract (Employee Contract)
    eocOptions: `${APP_URL}/api/end-of-contract/options`,
    eocList:    `${APP_URL}/api/end-of-contract`,
    eocExport:  `${APP_URL}/api/end-of-contract/export`,
};