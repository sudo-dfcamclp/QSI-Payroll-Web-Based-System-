// report-handlers.js
import Swal from 'sweetalert2';

const NO_DONE_PAYROLL_MESSAGE = 'No Done Payroll. Save at least one employee payroll (status: Done) in this cutoff first.';

function swalTheme() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        background: isDark ? '#1f2937' : '#ffffff',
        color: isDark ? '#e5e7eb' : '#111827',
    };
}

/**
 * Gawing human-readable ang error ng Generate Report / Generate Payslip.
 */
function buildGenerateError(status, errorData, fallbackMessage, doneCount) {
    const serverMessage = String(errorData?.message || '').trim();

    if (/no\s+(done\s+)?payroll/i.test(serverMessage) || (status === 500 && doneCount === 0)) {
        const error = new Error(NO_DONE_PAYROLL_MESSAGE);
        error.noDonePayroll = true;
        return error;
    }

    if (serverMessage) return new Error(serverMessage);

    if (status === 500) {
        return new Error('Server error (500). Please try again or contact your administrator.');
    }

    return new Error(fallbackMessage);
}

export function createReportHandlers({ panel, view, get, ctx }) {
    async function handleGenerateReport() {
        const activeClientId = String(view.dataset.clientId || '');
        const activePeriodId = String(view.dataset.periodId || '');

        if (!activeClientId || !activePeriodId) {
            Swal.fire({
                icon: 'warning',
                title: 'Missing Data',
                text: 'Please select a client and cutoff first.',
                ...swalTheme(),
            });
            return;
        }

        // Iwas error 500: kailangan ng kahit isang Done payroll
        if (Number(view.dataset.doneCount || 0) === 0) {
            Swal.fire({
                icon: 'info',
                title: 'No Done Payroll',
                text: NO_DONE_PAYROLL_MESSAGE,
                ...swalTheme(),
            });
            return;
        }

        const checkpoints = [
            { percent: 1, delay: 0, msg: 'Initializing...' },
            { percent: 25, delay: 400, msg: 'Loading payroll records...' },
            { percent: 50, delay: 900, msg: 'Processing employees...' },
            { percent: 75, delay: 1700, msg: 'Computing totals...' },
            { percent: 100, delay: 2600, msg: 'Finalizing file...' },
        ];
        const timeoutIds = [];

        Swal.fire({
            title: '<span class="text-lg font-semibold text-gray-800 dark:text-gray-100">Processing Excel file...</span>',
            html: `<div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-4 mt-3 overflow-hidden"><div id="swal-progress-bar" class="bg-green-600 dark:bg-green-500 h-4 rounded-full transition-all duration-300 ease-out" style="width: 0%"></div></div><p id="swal-progress-text" class="text-sm font-bold text-green-600 dark:text-green-400 mt-2">0%</p><p id="swal-progress-msg" class="text-xs text-gray-500 dark:text-gray-400 mt-1">Starting...</p>`,
            ...swalTheme(),
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                const progressBar = document.getElementById('swal-progress-bar');
                const progressText = document.getElementById('swal-progress-text');
                const progressMsg = document.getElementById('swal-progress-msg');

                checkpoints.forEach(({ percent, delay, msg }) => {
                    const id = setTimeout(() => {
                        if (progressBar) progressBar.style.width = `${percent}%`;
                        if (progressText) progressText.textContent = `${percent}%`;
                        if (progressMsg && msg) progressMsg.textContent = msg;
                    }, delay);
                    timeoutIds.push(id);
                });

                const holdId = setTimeout(() => {
                    if (progressMsg && progressText?.textContent === '100%') {
                        progressMsg.textContent = 'Almost done, wrapping up...';
                    }
                }, 4000);
                timeoutIds.push(holdId);

                Swal.getPopup().dataset.timeoutIds = JSON.stringify(timeoutIds);
            },
        });

        const clearAllTimeouts = () => {
            try {
                const ids = JSON.parse(Swal.getPopup()?.dataset.timeoutIds || '[]');
                ids.forEach(id => clearTimeout(id));
            } catch (_) {}
        };

        try {
            const reportUrl = view.dataset.reportUrl;
            if (!reportUrl) throw new Error('Report URL is not configured.');

            const url = new URL(reportUrl, window.location.origin);
            url.searchParams.set('client_id', activeClientId);
            url.searchParams.set('period_id', activePeriodId);

            const response = await fetch(url.toString(), {
                method: 'GET',
                headers: {
                    'Accept': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                throw buildGenerateError(
                    response.status,
                    errorData,
                    'Failed to generate report.',
                    Number(view.dataset.doneCount || 0)
                );
            }

            clearAllTimeouts();

            const progressBar = document.getElementById('swal-progress-bar');
            const progressText = document.getElementById('swal-progress-text');
            const progressMsg = document.getElementById('swal-progress-msg');
            if (progressBar) progressBar.style.width = '100%';
            if (progressText) progressText.textContent = '100%';
            if (progressMsg) progressMsg.textContent = 'Done!';

            const blob = await response.blob();
            const downloadUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = downloadUrl;
            a.download = `Payroll_Report_Client${activeClientId}_Period${activePeriodId}.xlsx`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(downloadUrl);

            Swal.close();
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: 'Report downloaded successfully.',
                timer: 2000,
                showConfirmButton: false,
                ...swalTheme(),
            });
        } catch (error) {
            console.error('Report generation error:', error);
            clearAllTimeouts();
            Swal.close();
            Swal.fire({
                icon: error.noDonePayroll ? 'info' : 'error',
                title: error.noDonePayroll ? 'No Done Payroll' : 'Error',
                text: error.message || 'An error occurred while generating the report.',
                ...swalTheme(),
            });
        }
    }

    async function handleGeneratePayslip() {
        const activeClientId = String(view.dataset.clientId || '');
        const activePeriodId = String(view.dataset.periodId || '');

        if (!activeClientId || !activePeriodId) {
            Swal.fire({
                icon: 'warning',
                title: 'Missing Data',
                text: 'Please select a client and cutoff first.',
                ...swalTheme(),
            });
            return;
        }

        // Iwas error 500: kailangan ng kahit isang Done payroll
        if (Number(view.dataset.doneCount || 0) === 0) {
            Swal.fire({
                icon: 'info',
                title: 'No Done Payroll',
                text: NO_DONE_PAYROLL_MESSAGE,
                ...swalTheme(),
            });
            return;
        }

        const checkpoints = [
            { percent: 1, delay: 0, msg: 'Initializing...' },
            { percent: 25, delay: 400, msg: 'Loading payroll records...' },
            { percent: 50, delay: 900, msg: 'Generating payslips...' },
            { percent: 75, delay: 1700, msg: 'Building PDF...' },
            { percent: 100, delay: 2600, msg: 'Finalizing file...' },
        ];
        const timeoutIds = [];

        Swal.fire({
            title: '<span class="text-lg font-semibold text-gray-800 dark:text-gray-100">Processing Payslip PDF...</span>',
            html: `<div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-4 mt-3 overflow-hidden"><div id="swal-payslip-progress-bar" class="bg-green-600 dark:bg-green-500 h-4 rounded-full transition-all duration-300 ease-out" style="width: 0%"></div></div><p id="swal-payslip-progress-text" class="text-sm font-bold text-green-600 dark:text-green-400 mt-2">0%</p><p id="swal-payslip-progress-msg" class="text-xs text-gray-500 dark:text-gray-400 mt-1">Starting...</p>`,
            ...swalTheme(),
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => {
                const progressBar = document.getElementById('swal-payslip-progress-bar');
                const progressText = document.getElementById('swal-payslip-progress-text');
                const progressMsg = document.getElementById('swal-payslip-progress-msg');

                checkpoints.forEach(({ percent, delay, msg }) => {
                    const id = setTimeout(() => {
                        if (progressBar) progressBar.style.width = `${percent}%`;
                        if (progressText) progressText.textContent = `${percent}%`;
                        if (progressMsg && msg) progressMsg.textContent = msg;
                    }, delay);
                    timeoutIds.push(id);
                });

                const holdId = setTimeout(() => {
                    if (progressMsg && progressText?.textContent === '100%') {
                        progressMsg.textContent = 'Almost done, wrapping up...';
                    }
                }, 4000);
                timeoutIds.push(holdId);

                Swal.getPopup().dataset.timeoutIds = JSON.stringify(timeoutIds);
            },
        });

        const clearAllTimeouts = () => {
            try {
                const ids = JSON.parse(Swal.getPopup()?.dataset.timeoutIds || '[]');
                ids.forEach(id => clearTimeout(id));
            } catch (_) {}
        };

        try {
            const payslipUrl = view.dataset.payslipUrl || '/api/employee-payroll/payslips/batch';
            const url = new URL(payslipUrl, window.location.origin);
            url.searchParams.set('client_id', activeClientId);
            url.searchParams.set('period_id', activePeriodId);

            const response = await fetch(url.toString(), {
                method: 'GET',
                headers: {
                    'Accept': 'application/pdf',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                throw buildGenerateError(
                    response.status,
                    errorData,
                    'Failed to generate payslip.',
                    Number(view.dataset.doneCount || 0)
                );
            }

            clearAllTimeouts();

            const progressBar = document.getElementById('swal-payslip-progress-bar');
            const progressText = document.getElementById('swal-payslip-progress-text');
            const progressMsg = document.getElementById('swal-payslip-progress-msg');
            if (progressBar) progressBar.style.width = '100%';
            if (progressText) progressText.textContent = '100%';
            if (progressMsg) progressMsg.textContent = 'Done!';

            const blob = await response.blob();
            const downloadUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = downloadUrl;
            a.download = `Payslips_Client${activeClientId}_Period${activePeriodId}.pdf`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(downloadUrl);

            Swal.close();
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: 'Payslip PDF downloaded successfully.',
                timer: 2000,
                showConfirmButton: false,
                ...swalTheme(),
            });
        } catch (error) {
            console.error('Payslip generation error:', error);
            clearAllTimeouts();
            Swal.close();
            Swal.fire({
                icon: error.noDonePayroll ? 'info' : 'error',
                title: error.noDonePayroll ? 'No Done Payroll' : 'Error',
                text: error.message || 'An error occurred while generating payslip.',
                ...swalTheme(),
            });
        }
    }

    return {
        handleGenerateReport,
        handleGeneratePayslip,
    };
}