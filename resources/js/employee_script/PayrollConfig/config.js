// Reads the app URL from the meta tag set in dashboard.blade.php
function getAppUrl() {
    return document.querySelector('meta[name="app-url"]')?.content || '';
}

export const API = {
    appUrl: getAppUrl(),
    sss: `${getAppUrl()}/api/payroll/configuration/sss`,
    pagibig: `${getAppUrl()}/api/payroll/configuration/pagibig`,
    philhealth: `${getAppUrl()}/api/payroll/configuration/philhealth`,
    tax: `${getAppUrl()}/api/payroll/configuration/tax`
};