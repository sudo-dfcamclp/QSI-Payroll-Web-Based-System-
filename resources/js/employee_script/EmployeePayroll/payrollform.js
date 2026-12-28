import { createPayrollComputation } from './payrollcomputation.js';
import { createOtherDeductionManager } from './otherdeduction.js';
import { createPayrollRetrieval } from './payrollretrieval.js';
import { createFormHelpers } from './form-helpers.js';
import { createEmployeeList } from './employee-list.js';
import { createCutoffControls } from './cutoff-controls.js';
import { createPermissionUI } from './permission-ui.js';
import { createReportHandlers } from './report-handlers.js';
import { createPreviewRenderer } from './preview-renderer.js';
import { createInputHandlers } from './input-handlers.js';
import { createActionButtons } from './action-buttons.js';
import permissionManager from '../../components/permission-manager.js';

export function initializePayrollForm(ctx, options = {}) {
    const panel = ctx.panel;
    const get = id => panel.querySelector(`#${id}`);
    const view = get('payrollTransactionView');
    if (!view) return;

    const clientName = options.clientName || get('payrollCutoffListView')?.dataset.clientName || '';
    const cutoff = options.cutoff || null;
    const clientId = String(options.clientId || cutoff?.client_id || view.dataset.clientId || '');
    const periodId = String(options.periodId || cutoff?.period_id || view.dataset.periodId || '');
    const formStateKey = `payroll_form_${clientId}_${periodId}`;

    if (clientId) view.dataset.clientId = clientId;
    if (periodId) view.dataset.periodId = periodId;
    if (options.computeUrl) view.dataset.computeUrl = options.computeUrl;
    if (options.payrollRetrievalUrl) view.dataset.payrollRetrievalUrl = options.payrollRetrievalUrl;
    if (options.saveUrl) view.dataset.saveUrl = options.saveUrl;
    if (options.cutoffStatusUrl) view.dataset.cutoffStatusUrl = options.cutoffStatusUrl;
    if (options.reportUrl) view.dataset.reportUrl = options.reportUrl;
    if (options.payslipUrl) view.dataset.payslipUrl = options.payslipUrl;

    if (get('payrollClientName')) get('payrollClientName').value = clientName;
    if (get('payrollSidebarClient')) get('payrollSidebarClient').textContent = clientName || '—';

    if (cutoff) {
        const formatDate = value => {
            if (!value) return '';
            const [year, month, day] = String(value).split('T')[0].split('-');
            return `${month}/${day}/${year}`;
        };
        const start = formatDate(cutoff.start_date);
        const end = formatDate(cutoff.end_date);
        const period = start && end ? `${start} - ${end}` : '';

        if (get('payrollCutoffPeriod')) get('payrollCutoffPeriod').value = period;
        if (get('payrollCutoffNumber')) get('payrollCutoffNumber').value = cutoff.cutoff_no ?? '';
        if (get('payrollSidebarCutoff')) get('payrollSidebarCutoff').textContent = period || '—';
        if (get('payrollPayDate')) get('payrollPayDate').value = cutoff.pay_date || '';
    }

    const pendingTab = get('payrollPendingTab');
    const doneTab = get('payrollDoneTab');

    let computation = null;
    let otherDeductionManager = null;
    let payrollRetrieval = null;

    const getDeductions = () => otherDeductionManager?.getDeductions() || [];

    const formHelpers = createFormHelpers({
        panel, view, get,
        clientId, periodId, formStateKey,
        cutoff, clientName,
        getDeductions,
        getOtherDeductionManager: () => otherDeductionManager,
    });

    const previewRenderer = createPreviewRenderer({ panel, view, get });

    const { refreshActionButtons } = createActionButtons({ view, get });

    const permissionUI = createPermissionUI({
        panel, view, get,
        getComputation: () => computation,
    });

    const reportHandlers = createReportHandlers({ panel, view, get, ctx });

    const cutoffControls = createCutoffControls({
        panel, view, get, ctx,
        getComputation: () => computation,
        formHelpers,
        refreshActionButtons,
    });

    computation = createPayrollComputation({
        panel, view, get, getDeductions,
        persistState: formHelpers.persistState,
    });

    otherDeductionManager = createOtherDeductionManager({
        panel, get,
        persistState: formHelpers.persistState,
        scheduleComputation: delay => computation?.scheduleComputation(delay),
    });

    payrollRetrieval = createPayrollRetrieval({
        panel, view, get,
        persistState: formHelpers.persistState,
        onSwitchStateChange: state => computation?.setSwitchState(state),
    });

    const employeeList = createEmployeeList({
        panel, view, get, clientId, periodId,
        getComputation: () => computation,
        getPayrollRetrieval: () => payrollRetrieval,
        getOtherDeductionManager: () => otherDeductionManager,
        formHelpers,
        previewRenderer,
        cutoffControls,
        getDeductions,
        refreshActionButtons,
    });

    const savedState = formHelpers.restoreState();

    permissionUI.applyPermissionUI();

    if (savedState?.switches) {
        computation.setSwitchState({
            switchSss: savedState.switches.deduct_sss,
            switchPagibig: savedState.switches.deduct_pagibig,
            switchPhilhealth: savedState.switches.deduct_philhealth,
            switchTax: savedState.switches.deduct_tax ?? true,
            switchCoverUp: savedState.switches.deduct_cover_up ?? false,
        });
        computation.skipBackendSwitchesOnce();
    }

    view.dataset.payrollComputedListener = 'true';
    formHelpers.bindViewListener('payroll:computed', event => {
        previewRenderer.renderPreviews(event.detail);
        otherDeductionManager?.render(event.detail);
        formHelpers.syncPayrollGroups(panel);
    });

    view.dataset.payrollSavedRecordListener = 'true';
    formHelpers.bindViewListener('payroll:saved-record-loaded', event => {
        const { otherDeductions, empId, payroll } = event.detail || {};
        if (payroll) {
            computation?.setSwitchState({
                switchSss: payroll.deduct_sss ?? true,
                switchPagibig: payroll.deduct_pagibig ?? true,
                switchPhilhealth: payroll.deduct_philhealth ?? true,
                switchTax: payroll.deduct_tax ?? true,
                switchCoverUp: payroll.deduct_cover_up ?? false,
            });
        }
        otherDeductionManager?.renderSavedDeductions(otherDeductions, empId);
        formHelpers.persistState();
        formHelpers.clampAllNumberInputs(panel);
        formHelpers.syncPayrollGroups(panel, { autoOpen: true });
    });

    view.dataset.payrollSavedListener = 'true';
    formHelpers.bindViewListener('payroll:saved', event => {
        console.log('Payroll saved:', event.detail);
    });

    formHelpers.bindViewListener('payroll:refresh-employees', () => {
        view.dataset.employeesLoaded = 'false';
        employeeList.loadEmployees();
    });

    if (!view.dataset.payrollTabsInitialized) {
        view.dataset.payrollTabsInitialized = 'true';
        pendingTab?.addEventListener('click', () => formHelpers.activatePayrollTab(pendingTab));
        doneTab?.addEventListener('click', () => formHelpers.activatePayrollTab(doneTab));
    }

    if (!view.dataset.payrollFormInitialized) {
        view.dataset.payrollFormInitialized = 'true';

        // ✅ Ipasa ang employeeList sa inputHandlers
        const inputHandlers = createInputHandlers({
            panel, view, get, formHelpers, reportHandlers, ctx,
            employeeList,
        });
        inputHandlers.attachInputHandlers();
        inputHandlers.attachExpandCollapseHandlers();
        inputHandlers.attachReportHandlers();
        inputHandlers.attachSearchHandlers();
    }

    const saveButton = get('payrollSaveButton');
    if (saveButton) {
        saveButton.onclick = async () => {
            formHelpers.persistState();
            await computation.savePayroll();
        };
    }

    const cutoffButton = get('payrollCloseCutoffButton');
    if (cutoffButton) {
        cutoffButton.onclick = cutoffControls.handleCutoffButtonClick;
    }

    formHelpers.activatePayrollTab(savedState?.activeTab === 'done' ? doneTab : pendingTab);
    refreshActionButtons();
    employeeList.loadEmployees();
    if (permissionManager.can('employee-payroll.update')) {
        otherDeductionManager?.preloadDeductionTypes();
    }
    formHelpers.clampAllNumberInputs(panel);
    formHelpers.syncPayrollGroups(panel, { autoOpen: true });
}