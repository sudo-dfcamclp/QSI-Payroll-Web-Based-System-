import Swal from 'sweetalert2';
import { API } from './config.js';
import permissionManager from '../../components/permission-manager.js';

import {
    allColumns, escapeHtml, getEmployeeName,
    renderExportRoot, renderStep1, renderReview,
    displayEmployees, displayClients, updateSelectionUI
} from './export-render.js';
import { createExportApi } from './export-api.js';
import { createExportReview } from './export-review.js';
import { createExportEvents } from './export-events.js';

export function createEmployeeBatchExport({ panel, get }) {
    const state = {
        clients: [],
        employees: [],
        selectedEmployees: new Set(),
        selectedColumns: new Set(allColumns),
        selectedClient: 'all',
        searchTerm: '',
        currentPage: 1,
        lastPage: 1,
        totalEmployees: 0,
        reviewPage: 1,
        reviewLastPage: 1,
        reviewTotal: 0,
        reviewEmployees: [],
        perPage: 20,
        searchTimer: null,
        requestNumber: 0,
        reviewRequestNumber: 0,
        isExporting: false,
        allColumns
    };

    const getRoot = () => get('employeeExportRoot');

    const ui = {
        displayEmployees: () => displayEmployees({
            get, employees: state.employees,
            selectedEmployees: state.selectedEmployees,
            totalEmployees: state.totalEmployees,
            getEmployeeName
        }),
        displayClients: () => displayClients({
            get, clients: state.clients, selectedClient: state.selectedClient
        }),
        updateSelectionUI: () => updateSelectionUI({
            get, selectedEmployees: state.selectedEmployees,
            currentPage: state.currentPage, lastPage: state.lastPage
        })
    };

    const review = createExportReview({ get, state });
    ui.renderReviewTable = review.renderReviewTable;
    ui.updateReviewPagination = review.updateReviewPagination;

    const api = createExportApi({ get, state, ui });

    function isDarkMode() {
        return document.documentElement.classList.contains('dark');
    }

    function swalBaseOptions() {
        const dark = isDarkMode();
        return {
            background: dark ? '#1f2937' : '#ffffff',
            color: dark ? '#f3f4f6' : '#1f2937',
            confirmButtonColor: '#16a34a', 
            cancelButtonColor: '#6b7280'   

        };
    }

    function createProgressModalHtml() {
        const dark = isDarkMode();
        const trackBg = dark ? '#374151' : '#e5e7eb';
        const barFrom = dark ? '#3b82f6' : '#2563eb';
        const barTo = dark ? '#60a5fa' : '#3b82f6';
        const textClr = dark ? '#9ca3af' : '#6b7280';

        return `
            <div class="swal-export-progress-wrap" style="text-align:left;width:100%;">
                <p id="swalExportProgressLabel" style="font-size:12px;margin-bottom:8px;color:${textClr};">
                    Preparing employees...
                </p>
                <div style="width:100%;height:10px;border-radius:9999px;background:${trackBg};overflow:hidden;">
                    <div id="swalExportProgressBar" style="height:100%;width:0%;border-radius:9999px;
                        background:linear-gradient(90deg,${barFrom},${barTo});transition:width 0.25s ease;"></div>
                </div>
                <p id="swalExportProgressPercent" style="margin-top:8px;font-size:12px;font-weight:600;
                    color:${dark ? '#e5e7eb' : '#374151'};text-align:right;">0%</p>
            </div>
        `;
    }

    function startFakeProgress() {
        let progress = 0;
        const labels = [
            { at: 0, text: 'Preparing employees...' },
            { at: 15, text: 'Gathering employee records...' },
            { at: 35, text: 'Formatting columns...' },
            { at: 55, text: 'Building spreadsheet...' },
            { at: 75, text: 'Applying styles...' },
            { at: 90, text: 'Finalizing workbook...' }
        ];

        const update = () => {
            const bar = document.getElementById('swalExportProgressBar');
            const percentText = document.getElementById('swalExportProgressPercent');
            const label = document.getElementById('swalExportProgressLabel');
            if (!bar) return;

            bar.style.width = `${progress}%`;
            if (percentText) percentText.textContent = `${Math.floor(progress)}%`;
            if (label) {
                const active = [...labels].reverse().find(item => progress >= item.at);
                if (active) label.textContent = active.text;
            }
        };

        const intervalId = setInterval(() => {
            if (progress < 90) {
                progress = Math.min(90, progress + Math.max(0.5, (90 - progress) * 0.06));
                update();
            }
        }, 200);

        return {
            async finish() {
                clearInterval(intervalId);
                const bar = document.getElementById('swalExportProgressBar');
                const percentText = document.getElementById('swalExportProgressPercent');
                const label = document.getElementById('swalExportProgressLabel');
                if (bar) bar.style.width = '100%';
                if (percentText) percentText.textContent = '100%';
                if (label) label.textContent = 'Done!';
                await new Promise(resolve => setTimeout(resolve, 300));
            },
            stop() { clearInterval(intervalId); }
        };
    }

    async function exportExcel() {
        // 🆕 Permission guard
        if (!permissionManager.can('employee-batch.create')) {
            await Swal.fire({
                ...swalBaseOptions(),
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to export employee batch.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#dc2626'
            });
            return;
        }

        if (state.isExporting) return;

        const selectedIds = Array.from(state.selectedEmployees);
        const columns = Array.from(state.selectedColumns);

        if (!selectedIds.length) {
            await Swal.fire({
                ...swalBaseOptions(), icon: 'warning',
                title: 'No employees selected',
                text: 'Please select at least one employee.',
                confirmButtonText: 'OK'
            });
            return;
        }

        if (!columns.length) {
            await Swal.fire({
                ...swalBaseOptions(), icon: 'warning',
                title: 'No columns selected',
                text: 'Please select at least one export column.',
                confirmButtonText: 'OK'
            });
            return;
        }

        const continueButton = get('employeeReviewContinue');
        state.isExporting = true;
        if (continueButton) {
            continueButton.disabled = true;
            continueButton.textContent = 'Generating Excel...';
        }

        Swal.fire({
            ...swalBaseOptions(),
            title: 'Generating Employee Info',
            html: createProgressModalHtml(),
            allowOutsideClick: false,
            allowEscapeKey: false,
            allowEnterKey: false,
            showConfirmButton: false,
            showCancelButton: false
        });

        const progress = startFakeProgress();

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const response = await fetch(API.export, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ ids: selectedIds, columns })
            });

            if (!response.ok) {
                let message = `Failed to generate export. HTTP ${response.status}`;
                try {
                    const errorData = await response.json();
                    if (errorData?.message) message = errorData.message;
                } catch (_) {}
                throw new Error(message);
            }

            const disposition = response.headers.get('Content-Disposition') || '';
            const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
            const filename = match
                ? decodeURIComponent(match[1])
                : `employee-export-${Date.now()}.xlsx`;

            const blob = await response.blob();
            await progress.finish();

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            // Delay revocation so the browser has time to begin the download.
            setTimeout(() => URL.revokeObjectURL(url), 1000);

            Swal.close();
            Swal.fire({
                ...swalBaseOptions(),
                icon: 'success',
                title: 'Export Ready',
                text: 'Your Excel file has been generated successfully.',
                confirmButtonText: 'OK',
                timer: 2500,
                timerProgressBar: true
            });
        } catch (error) {
            progress.stop();
            console.error('[Employee Export]', error);
            Swal.close();
            Swal.fire({
                ...swalBaseOptions(),
                icon: 'error',
                title: 'Export Failed',
                text: error.message || 'Unable to generate export.',
                confirmButtonText: 'OK'
            });
        } finally {
            state.isExporting = false;
            if (continueButton) {
                continueButton.disabled = false;
                continueButton.textContent = 'Continue to Export';
            }
        }
    }

    async function showReviewStep() {
        if (!state.selectedEmployees.size) return;
        state.reviewPage = 1;

        const root = getRoot();
        if (!root) return;

        root.innerHTML = renderReview(state.selectedEmployees.size);
        events.mountReviewEvents();
        await api.loadReviewEmployees();
    }

    function showSelectionStep() {
        const root = getRoot();
        if (!root) return;

        root.innerHTML = renderStep1();
        events.mountStep1Events();
        ui.displayClients();
        ui.displayEmployees();
        ui.updateSelectionUI();
    }

    const actions = {
        loadEmployees: api.loadEmployees,
        loadReviewEmployees: api.loadReviewEmployees,
        showReviewStep,
        showSelectionStep,
        exportExcel
    };

    const events = createExportEvents({ get, state, actions, ui });

    function render() {
        return renderExportRoot();
    }

    function mount() {
        events.mountStep1Events();
        ui.updateSelectionUI();
        api.loadData();
    }

    return { render, mount };
}