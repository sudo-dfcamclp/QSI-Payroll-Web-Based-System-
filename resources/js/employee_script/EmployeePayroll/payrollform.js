import { saveModuleState, getModuleState } from '../../components/localstorage.js';
import Swal from 'sweetalert2';
import { createPayrollComputation } from './payrollcomputation.js';
import { createOtherDeductionManager } from './otherdeduction.js';
import { createPayrollRetrieval } from './payrollretrieval.js';
import permissionManager from '../../components/permission-manager.js';  

/**
 * ✅ SweetAlert dark/light theme helper.
 * Tinatawag tuwing may Swal.fire() para laging updated ang theme
 * (kahit nag-toggle ng dark mode habang bukas ang page).
 *
 * Gamit: Swal.fire({ icon: 'error', title: '...', ...swalTheme() });
 */
function swalTheme() {
  const isDark = document.documentElement.classList.contains('dark');
  return {
    background: isDark ? '#1f2937' : '#ffffff',
    color: isDark ? '#e5e7eb' : '#111827'
  };
}

/**
 * ✅ Escape ng text bago ilagay sa SweetAlert html (pangalan ng employee, atbp).
 */
function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * ✅ Mark as Done / Reopen button settings.
 * ALLOW_REOPEN = false kung ayaw mong may Reopen ang Done na cutoff.
 * ⚠️ Dapat tugma sa ALLOW_CUTOFF_REOPEN sa PayrollCutoffController.php
 * (ang backend ang totoong proteksyon).
 */
const ALLOW_REOPEN = true;

const CUTOFF_BUTTON_BASE = 'w-full sm:w-auto justify-center inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer';
const CUTOFF_BUTTON_OPEN = `${CUTOFF_BUTTON_BASE} bg-green-600 hover:bg-green-700`;
const CUTOFF_BUTTON_DONE = `${CUTOFF_BUTTON_BASE} bg-amber-500 hover:bg-amber-600`;

const CUTOFF_BADGE_BASE = 'inline-flex w-full sm:w-auto justify-center items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold';
const CUTOFF_BADGE_OPEN = `${CUTOFF_BADGE_BASE} bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300`;
const CUTOFF_BADGE_DONE = `${CUTOFF_BADGE_BASE} bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300`;

/**
 * ✅ Payroll Status badge ng napiling employee (Employee Details).
 * Pending = amber, Done = green.
 */
const PAYROLL_STATUS_BASE = 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold';
const PAYROLL_STATUS_PENDING = `${PAYROLL_STATUS_BASE} bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300`;
const PAYROLL_STATUS_DONE = `${PAYROLL_STATUS_BASE} bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300`;

/**
 * ✅ Message kapag wala pang Done na payroll sa cutoff.
 * Ginagamit sa Generate Payroll Report at Generate Payslip.
 */
const NO_DONE_PAYROLL_MESSAGE = 'No Done Payroll. Save at least one employee payroll (status: Done) in this cutoff first.';

/**
 * ✅ Gawing human-readable ang error ng Generate Report / Generate Payslip.
 *  - Kapag 500 at walang Done payroll sa cutoff → "No Done Payroll"
 *  - Kapag may sariling message ang server → iyon ang ipapakita
 *  - Kapag 500 na walang message → "Server error (500)" na may paliwanag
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

/**
 * ✅ Clamp ang isang number input sa min/max attribute nito.
 * Tumatanggap ng negative values kung min ay negative.
 * I-return ang clamped na number, o null kung invalid.
 */
function clampInputValue(input) {
  if (!input || input.type !== 'number') return null;

  const raw = input.value;
  if (raw === '' || raw === '-' || raw === '.' || raw === '-.') return null;

  const num = Number(raw);
  if (!Number.isFinite(num)) return null;

  const min = input.min !== '' ? Number(input.min) : -Infinity;
  const max = input.max !== '' ? Number(input.max) : Infinity;

  let clamped = num;
  if (num < min) clamped = min;
  if (num > max) clamped = max;

  if (clamped !== num) {
    input.value = String(clamped);
  }

  return clamped;
}

/**
 * ✅ Habang nagta-type, putulin agad ang digits kung lumampas sa max.
 * Halimbawa: max=31, nag-type ng "999" → maging "31".
 * Pinipigilan din ang sobrang haba ng decimal (max 2 decimal places).
 *
 * ⚠️ FIXED: Hindi na natin ini-clamp pabalik sa MIN habang nagta-type.
 * Ang min clamp ay hinahayaan sa change/blur events (clampInputValue).
 * Ito ang pumipigil sa "naka-lock sa 0" na behavior ng NW fields.
 */
function enforceMaxOnInput(input) {
  if (!input || input.type !== 'number') return;

  const max = input.max !== '' ? Number(input.max) : Infinity;

  let raw = input.value;
  if (raw === '' || raw === '-' || raw === '.') return;

  // Limitahan ang decimal places sa 2
  const dotIndex = raw.indexOf('.');
  if (dotIndex !== -1 && raw.length - dotIndex - 1 > 2) {
    raw = raw.slice(0, dotIndex + 3);
    input.value = raw;
  }

  // Limitahan ang integer digits base sa max
  const sign = raw.startsWith('-') ? '-' : '';
  const absRaw = sign ? raw.slice(1) : raw;
  const integerPart = absRaw.split('.')[0];
  const decimalPart = absRaw.includes('.') ? '.' + absRaw.split('.')[1] : '';

  const maxAbs = Math.abs(max);
  const maxIntDigits = Number.isFinite(maxAbs) && maxAbs > 0
    ? String(Math.floor(maxAbs)).length
    : 9;

  if (integerPart.length > maxIntDigits) {
    const trimmedInt = integerPart.slice(0, maxIntDigits);
    input.value = sign + trimmedInt + decimalPart;
  }

  // ✅ I-clamp lang kapag lumampas sa MAX habang nagta-type
  const num = Number(input.value);
  if (!Number.isFinite(num)) return;

  if (num > max) {
    input.value = String(max);
  }
}

/**
 * ✅ I-clamp lahat ng number inputs sa panel.
 */
function clampAllNumberInputs(panel) {
  panel.querySelectorAll('input[type="number"]').forEach(input => {
    clampInputValue(input);
  });
}

/**
 * ✅ Preview colors: gray kapag ₱0.00, green kapag may halaga.
 * Earnings previews lang ang apektado (may class na `payroll-preview`).
 * Hindi ginagalaw ang red deduction previews.
 */
const PREVIEW_ACTIVE = ['border-green-200', 'bg-green-50', 'text-green-700', 'dark:border-green-900', 'dark:bg-green-900/20', 'dark:text-green-400'];
const PREVIEW_MUTED = ['border-gray-200', 'bg-gray-50', 'text-gray-400', 'dark:border-gray-700', 'dark:bg-gray-900/40', 'dark:text-gray-500'];

const BADGE_FILLED = ['bg-green-100', 'text-green-700', 'dark:bg-green-900/40', 'dark:text-green-300'];
const BADGE_EMPTY = ['bg-gray-100', 'text-gray-500', 'dark:bg-gray-700', 'dark:text-gray-400'];

/**
 * ✅ I-update ang "n filled" badge ng bawat Earnings group.
 *
 * autoOpen = true  → bubuksan ang may laman, isasara ang wala
 *                    (maliban sa may data-default-open).
 * autoOpen = false → badge lang ang ia-update; hindi gagalawin ang open/close
 *                    para hindi masira ang manual toggle ng user.
 */
function syncPayrollGroups(panel, { autoOpen = false } = {}) {
  panel.querySelectorAll('[data-payroll-group]').forEach(group => {
    let filled = 0;
    group.querySelectorAll('input[type="number"]').forEach(input => {
      const num = Number(input.value);
      if (input.value !== '' && Number.isFinite(num) && num !== 0) filled++;
    });

    const badge = group.querySelector('[data-group-badge]');
    if (badge) {
      badge.textContent = filled ? `${filled} filled` : 'Empty';
      badge.classList.remove(...BADGE_FILLED, ...BADGE_EMPTY);
      badge.classList.add(...(filled ? BADGE_FILLED : BADGE_EMPTY));
    }

    if (autoOpen) {
      group.open = filled > 0 || group.hasAttribute('data-default-open');
    }
  });
}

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
  const pendingPanel = get('payrollPendingPanel');
  const donePanel = get('payrollDonePanel');

  let computation = null;
  let otherDeductionManager = null;

  const getDeductions = () => otherDeductionManager?.getDeductions() || [];

  /**
   * ✅ I-update ang "Payroll Status" badge sa Employee Details.
   * status: 'pending' | 'done'
   */
  function setPayrollStatusBadge(status) {
    const el = get('payrollStatus');
    if (!el) return;
    const isDone = status === 'done';
    el.className = isDone ? PAYROLL_STATUS_DONE : PAYROLL_STATUS_PENDING;
    el.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${isDone ? 'bg-green-500' : 'bg-amber-500'}"></span>${isDone ? 'Done' : 'Pending'}`;
  }

  /**
   * ✅ View-level event listeners na laging pinakabagong closure ang gamit.
   * Kapag muling na-initialize ang form sa parehong #payrollTransactionView
   * (ibang cutoff), tinatanggal muna ang lumang handler bago ilagay ang bago,
   * para hindi tumawag ang stale loadEmployees / computation / otherDeductionManager.
   */
  const viewHandlers = view.__payrollViewHandlers || (view.__payrollViewHandlers = {});

  function bindViewListener(eventName, handler) {
    if (viewHandlers[eventName]) {
      view.removeEventListener(eventName, viewHandlers[eventName]);
    }
    viewHandlers[eventName] = handler;
    view.addEventListener(eventName, handler);
  }

  function persistState() {
    if (!clientId || !periodId) return;

    const fields = {};
    panel.querySelectorAll('input[id], select[id], textarea[id]').forEach(input => {
      if (['payrollClientName', 'payrollCutoffPeriod', 'payrollCutoffNumber', 'payrollPayDate', 'switchSss', 'switchPagibig', 'switchPhilhealth', 'switchTax'].includes(input.id)) return;
      fields[input.id] = input.value;
    });

    const switches = {
      deduct_sss: get('switchSss')?.checked ?? true,
      deduct_pagibig: get('switchPagibig')?.checked ?? true,
      deduct_philhealth: get('switchPhilhealth')?.checked ?? true,
      deduct_tax: get('switchTax')?.checked ?? true,
      deduct_cover_up: get('switchCoverUp')?.checked ?? false
    };

    const data = {
      clientId,
      clientName,
      periodId,
      cutoff: cutoff ? {
        period_id: cutoff.period_id,
        cutoff_no: cutoff.cutoff_no,
        start_date: cutoff.start_date,
        end_date: cutoff.end_date,
        pay_date: cutoff.pay_date
      } : null,
      fields,
      deductions: getDeductions(),
      switches,
      activeTab: view.dataset.activePayrollTab || 'pending',
      selectedEmployeeId: view.dataset.selectedEmployeeId || '',
      selectedEmployeeRates: view.dataset.selectedEmployeeRates || '[]',
      selectedPayrollStatus: view.dataset.selectedPayrollStatus || '',
      savedAt: new Date().toISOString()
    };

    saveModuleState(formStateKey, data, 'session');
  }

  otherDeductionManager = createOtherDeductionManager({
    panel,
    get,
    persistState,
    scheduleComputation: delay => computation?.scheduleComputation(delay)
  });

  const payrollRetrieval = createPayrollRetrieval({
    panel,
    view,
    get,
    persistState,
    onSwitchStateChange: state => computation?.setSwitchState(state)
  });

  function restoreOtherDeductions(deductions = []) {
    const savedDeductions = Array.isArray(deductions) ? deductions : [];
    otherDeductionManager?.restoreManualDeductions(savedDeductions);
  }

  function activatePayrollTab(activeTab) {
    const showPending = activeTab === pendingTab;
    pendingPanel?.classList.toggle('hidden', !showPending);
    donePanel?.classList.toggle('hidden', showPending);
    donePanel?.classList.toggle('flex', !showPending);
    pendingTab?.setAttribute('aria-selected', String(showPending));
    doneTab?.setAttribute('aria-selected', String(!showPending));

    const activeClasses = ['bg-white', 'font-semibold', 'text-green-700', 'shadow-sm', 'dark:bg-gray-700', 'dark:text-green-400'];
    const inactiveClasses = ['font-medium', 'text-gray-500', 'dark:text-gray-400'];

    [pendingTab, doneTab].forEach((tab, index) => {
      if (!tab) return;
      const isActive = showPending ? index === 0 : index === 1;
      tab.classList.remove(...activeClasses, ...inactiveClasses);
      tab.classList.add(...(isActive ? activeClasses : inactiveClasses));
    });

    view.dataset.activePayrollTab = showPending ? 'pending' : 'done';
    if (view.dataset.payrollFormInitialized === 'true') persistState();
  }

  // ============================================================
  // ✅ CUTOFF STATUS (Mark as Done / Reopen)
  // ============================================================

  /**
   * I-update ang lahat ng control base sa status ng cutoff:
   *  - Open + may pending      → Mark as Done (disabled, may tooltip)
   *  - Open + walang pending   → Mark as Done (enabled)
   *  - Done (closed)           → Reopen Cutoff (o nakatago kung ALLOW_REOPEN = false)
   *                              + naka-lock ang form at Save button
   */
  function updateCutoffControls({ isClosed, pendingCount = 0, totalCount = 0 }) {
    view.dataset.cutoffClosed = String(Boolean(isClosed));
    view.dataset.pendingCount = String(pendingCount);
    view.dataset.totalCount = String(totalCount);

    // Lock / unlock ang form
    computation?.setLocked(isClosed);

    // Add Deduction button (Save / Generate buttons: tingnan ang refreshActionButtons)
    const addDeductionButton = get('payrollAddDeductionButton');
    if (addDeductionButton) {
      addDeductionButton.disabled = isClosed;
      addDeductionButton.classList.toggle('cursor-not-allowed', isClosed);
      addDeductionButton.classList.toggle('cursor-pointer', !isClosed);
    }

    // Save / Generate Report / Generate Payslip
    refreshActionButtons();

    // Status badge (optional; null-safe kung tinanggal na sa Blade)
    const badge = get('payrollCutoffStatusBadge');
    if (badge) {
      badge.className = isClosed ? CUTOFF_BADGE_DONE : CUTOFF_BADGE_OPEN;
      badge.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${isClosed ? 'bg-green-500' : 'bg-gray-400'}"></span>${isClosed ? 'Cutoff: Done' : 'Cutoff: Open'}`;
    }

    // Main button
    const button = get('payrollCloseCutoffButton');
    if (!button) return;

    if (isClosed) {
      button.className = CUTOFF_BUTTON_DONE;
      button.classList.toggle('hidden', !ALLOW_REOPEN);
      button.innerHTML = '<i class="fa-solid fa-lock-open"></i><span>Reopen Cutoff</span>';
      button.disabled = false;
      button.title = 'Reopen this cutoff so payroll can be edited again.';
      return;
    }

    button.className = CUTOFF_BUTTON_OPEN;
    button.innerHTML = '<i class="fa-solid fa-circle-check"></i><span>Mark as Done</span>';

    if (totalCount === 0) {
      button.disabled = true;
      button.title = 'No employees to process in this cutoff.';
    } else if (pendingCount > 0) {
      button.disabled = true;
      button.title = `${pendingCount} employee(s) still pending. Finish all payroll first.`;
    } else {
      button.disabled = false;
      button.title = 'All payroll is done. Mark this cutoff as done to lock it.';
    }
  }

  function refreshCutoffControlsFromDataset() {
    updateCutoffControls({
      isClosed: view.dataset.cutoffClosed === 'true',
      pendingCount: Number(view.dataset.pendingCount || 0),
      totalCount: Number(view.dataset.totalCount || 0)
    });
  }

  // ============================================================
  // ✅ ACTION BUTTONS (Save / Generate Report / Generate Payslip)
  // ============================================================

  /**
   * I-enable o i-gray out ang isang button, may tooltip kapag disabled.
   */
  function setButtonEnabled(button, enabled, disabledTitle = '') {
    if (!button) return;

    button.disabled = !enabled;
    button.classList.toggle('opacity-50', !enabled);
    button.classList.toggle('cursor-not-allowed', !enabled);
    button.classList.toggle('cursor-pointer', enabled);

    if (enabled) {
      button.removeAttribute('title');
    } else if (disabledTitle) {
      button.title = disabledTitle;
    }
  }

  /**
   * Rules:
   *  - Save Payroll          → may napiling employee, tapos na ang pag-load ng listahan,
   *                            at hindi Done (closed) ang cutoff.
   *  - Generate Report/Slip  → kailangan ng kahit isang employee sa Done.
   * Tinatawag tuwing may nagbago: load ng employees, pagpili ng employee, status ng cutoff.
   */
  function refreshActionButtons() {
    const employeesReady = view.dataset.employeesLoaded === 'true';
    const hasEmployee = Boolean(view.dataset.selectedEmployeeId);
    const isClosed = view.dataset.cutoffClosed === 'true';
    const doneTotal = Number(view.dataset.doneCount || 0);

    // Save Payroll
    let saveTitle = '';
    if (!employeesReady) saveTitle = 'Loading employees...';
    else if (!hasEmployee) saveTitle = 'Select an employee first.';
    else if (isClosed) saveTitle = 'This cutoff is already done. Editing is disabled.';

    setButtonEnabled(
      get('payrollSaveButton'),
      employeesReady && hasEmployee && !isClosed,
      saveTitle
    );

    // Generate Payroll Report / Generate Payslip
    const hasDonePayroll = employeesReady && doneTotal > 0;
    const generateTitle = employeesReady
      ? 'No Done Payroll yet. Save at least one employee payroll first.'
      : 'Loading employees...';

    setButtonEnabled(get('payrollGenerateReportButton'), hasDonePayroll, generateTitle);
    setButtonEnabled(get('payrollGeneratePayslipButton'), hasDonePayroll, generateTitle);
  }

    // 🆕 Apply permission-driven UI (hide buttons, lock form for read-only users)
  function applyPermissionUI() {
    const canCreate = permissionManager.can('employee-payroll.create');
    const canUpdate = permissionManager.can('employee-payroll.update');

    // Add Cutoff button
    const addCutoffButton = get('payrollAddCutoffButton');
    if (addCutoffButton) {
      addCutoffButton.dataset.perm = 'employee-payroll.create';
      if (!canCreate) {
        addCutoffButton.hidden = true;
      }
    }

    // Save button
    const saveButton = get('payrollSaveButton');
    if (saveButton) {
      saveButton.dataset.perm = 'employee-payroll.update';
      if (!canUpdate) {
        saveButton.hidden = true;
      }
    }

    // Mark as Done / Reopen button
    const closeCutoffButton = get('payrollCloseCutoffButton');
    if (closeCutoffButton) {
      closeCutoffButton.dataset.perm = 'employee-payroll.update';
      if (!canUpdate) {
        closeCutoffButton.hidden = true;
      }
    }

    // Add Deduction button
    const addDeductionButton = get('payrollAddDeductionButton');
    if (addDeductionButton) {
      addDeductionButton.dataset.perm = 'employee-payroll.update';
      if (!canUpdate) {
        addDeductionButton.hidden = true;
      }
    }

    // If user lacks update, force-lock the form
    if (!canUpdate) {
      computation?.setLocked(true);
    }

    if (window.permissionReady) {
      window.permissionReady.then(() => permissionManager.apply(panel));
    } else {
      permissionManager.apply(panel);
    }
  }


  async function submitCutoffStatus(newStatus) {
    // 🆕 Permission guard — Mark as Done / Reopen requires employee-payroll.update
    if (!permissionManager.can('employee-payroll.update')) {
      throw new Error('You do not have permission to change the cutoff status.');
    }

    const activeClientId = String(view.dataset.clientId || '');
    const activePeriodId = String(view.dataset.periodId || '');
    const baseUrl = view.dataset.cutoffStatusUrl;

    if (!baseUrl || !activeClientId || !activePeriodId) {
      throw new Error('Missing client, cutoff, or status URL.');
    }

    const url = `${baseUrl.replace(/\/+$/, '')}/${encodeURIComponent(activePeriodId)}/status`;

    const response = await fetch(url, {
      method: 'PATCH',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
      },
      credentials: 'same-origin',
      body: JSON.stringify({ client_id: activeClientId, status: newStatus })
    });

    let data = {};
    try { data = await response.json(); } catch { /* ignore */ }

    if (!response.ok || data.success === false) {
      const error = new Error(
        data?.errors?.status?.[0] ||
        data?.message ||
        'Unable to update cutoff status.'
      );
      error.pendingEmployees = Array.isArray(data?.errors?.pending_employees)
        ? data.errors.pending_employees
        : [];
      throw error;
    }

    return data;
  }

  async function handleCutoffButtonClick() {
    const isClosed = view.dataset.cutoffClosed === 'true';
    if (isClosed && !ALLOW_REOPEN) return;

    const newStatus = isClosed ? 0 : 1;
    const button = get('payrollCloseCutoffButton');

    // ✅ Ang text ay sumusunod sa ALLOW_REOPEN
    const closeWarning = ALLOW_REOPEN
      ? 'Once done, payroll in this cutoff can no longer be edited until the cutoff is reopened.'
      : 'Once done, payroll in this cutoff can no longer be edited or reopened.';

    const confirmation = await Swal.fire({
      icon: 'warning',
      title: isClosed ? 'Reopen this cutoff?' : 'Mark this cutoff as done?',
      text: isClosed
        ? 'Payroll in this cutoff can be edited again.'
        : closeWarning,
      showCancelButton: true,
      confirmButtonText: isClosed ? 'Yes, reopen' : 'Yes, mark as done',
      cancelButtonText: 'Cancel',
      confirmButtonColor: isClosed ? '#f59e0b' : '#16a34a',
      ...swalTheme()
    });

    if (!confirmation.isConfirmed) return;

    if (button) button.disabled = true;

    try {
      const result = await submitCutoffStatus(newStatus);

      // Instant feedback, tapos i-refresh ang employee list para sa totoong bilang.
      updateCutoffControls({
        isClosed: newStatus === 1,
        pendingCount: Number(view.dataset.pendingCount || 0),
        totalCount: Number(view.dataset.totalCount || 0)
      });

      // Para sa listahan ng cutoff kapag bumalik ang user doon.
      if (ctx.currentCutoffs) {
        const item = ctx.currentCutoffs.find(c => String(c.period_id) === String(view.dataset.periodId));
        if (item) item.status = newStatus;
      }

      Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: result?.message || (newStatus === 1 ? 'Cutoff marked as done.' : 'Cutoff reopened.'),
        showConfirmButton: false,
        timer: 2500,
        timerProgressBar: true,
        ...swalTheme()
      });

      view.dispatchEvent(new CustomEvent('payroll:refresh-employees', { bubbles: true }));
    } catch (error) {
      const pending = error.pendingEmployees || [];
      const listHtml = pending.length
        ? `<ul class="mt-3 max-h-48 overflow-y-auto text-left text-sm list-disc pl-6">${pending.slice(0, 15).map(name => `<li>${escapeHtml(name)}</li>`).join('')}</ul>${pending.length > 15 ? `<p class="mt-2 text-xs opacity-70">...and ${pending.length - 15} more</p>` : ''}`
        : '';

      Swal.fire({
        icon: 'error',
        title: 'Cannot update cutoff',
        html: `<p>${escapeHtml(error.message || 'Unable to update cutoff status.')}</p>${listHtml}`,
        ...swalTheme()
      });

      refreshCutoffControlsFromDataset();
    }
  }

  function restoreState() {
    const saved = getModuleState(formStateKey, 'session');
    if (!saved || Object.keys(saved).length === 0) return null;
    if (String(saved.clientId) !== clientId || String(saved.periodId) !== periodId) return null;

    Object.entries(saved.fields || {}).forEach(([id, value]) => {
      const input = get(id);
      if (input && 'value' in input) {
        input.value = value ?? '';
        // ✅ I-clamp ang restored value sa min/max
        if (input.type === 'number') clampInputValue(input);
      }
    });

    if (saved.switches) {
      if (get('switchSss')) get('switchSss').checked = saved.switches.deduct_sss;
      if (get('switchPagibig')) get('switchPagibig').checked = saved.switches.deduct_pagibig;
      if (get('switchPhilhealth')) get('switchPhilhealth').checked = saved.switches.deduct_philhealth;
      if (get('switchTax')) get('switchTax').checked = saved.switches.deduct_tax ?? true;
      if (get('switchCoverUp')) get('switchCoverUp').checked = saved.switches.deduct_cover_up ?? false;
    }

    restoreOtherDeductions(saved.deductions || []);
    view.dataset.selectedEmployeeId = saved.selectedEmployeeId || '';
    view.dataset.selectedEmployeeRates = saved.selectedEmployeeRates || '[]';
    view.dataset.selectedPayrollStatus = saved.selectedPayrollStatus || '';
    view.dataset.activePayrollTab = saved.activeTab || 'pending';

    return saved;
  }

  const savedState = restoreState();

  computation = createPayrollComputation({ panel, view, get, getDeductions, persistState });

    applyPermissionUI();

  if (savedState?.switches) {
    computation.setSwitchState({
      switchSss: savedState.switches.deduct_sss,
      switchPagibig: savedState.switches.deduct_pagibig,
      switchPhilhealth: savedState.switches.deduct_philhealth,
      switchTax: savedState.switches.deduct_tax ?? true,
      switchCoverUp: savedState.switches.deduct_cover_up ?? false
    });
    computation.skipBackendSwitchesOnce();
  }
  const previewMap = {
    earnings: {
      basic_pay: 'previewDaysWorked',
      regular_ot_pay: 'previewRegularOT',
      night_diff_pay: 'previewNightDiff',
      rest_day_ot_pay: 'previewRestDay',
      sunday_ot_pay: 'previewRestDayOT',
      special_holiday_pay: 'previewSpecialHoliday',
      special_holiday_ot_pay: 'previewSpecialHolidayOT',
      excess_ot_pay: 'previewSpecialHolidayRestDay',
      excess_sun_special_ot_pay: 'previewSpecialHolidayRestDayOT',
      regular_holiday_pay: 'previewLegalHoliday',
      regular_holiday_ot_pay: 'previewLegalHolidayOT',
      excess_legal_hol_ot_pay: 'previewLegalHolidayRestDay',
      excess_sun_legal_ot_pay: 'previewLegalHolidayRestDayOT',
      sick_leave_pay: 'previewSickLeave',
      vacation_leave_pay: 'previewVacationLeave',
      allowance: 'previewFixedAllowance',
      load_allow: 'previewLoadAllowance',
      meal_allow: 'previewMealAllowance',
      transpo_allow: 'previewTranspoAllowance',
      salary_adjustment: 'previewAdjustment',
      incentive_pay: 'previewIncentive',
      ecola_pay: 'previewEcola',
      thirteenth_month_pay: 'preview13thMonth'
    },
    deductions: {
      absent_ded: 'previewDaysAbsent',
      tardy_ded: 'previewLateHours',
      sss_ee: 'previewSSS',
      pagibig_ee: 'previewPagibig',
      philhealth_ee: 'previewPhilhealth',
      wtax: 'previewWithholdingTax'
    }
  };

  /**
   * ✅ Format ng money na hindi nag-o-overflow.
   * Kung masyadong mahaba ang string, i-scale down ang font-size o i-truncate.
   */
  function formatMoneySafe(value) {
    const num = Number(value) || 0;

    // Safety cap: kung sobrang laki, i-show bilang ">₱999,999,999.99"
    const ABSOLUTE_MAX = 999_999_999.99;
    if (Math.abs(num) > ABSOLUTE_MAX) {
      return num < 0 ? '−₱999,999,999.99+' : '₱999,999,999.99+';
    }

    return new Intl.NumberFormat('en-PH', {
      style: 'currency',
      currency: 'PHP',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }).format(num);
  }

  /**
   * ✅ I-render ang preview text nang may auto-shrink para hindi mag-overflow.
   * ✅ Gray kapag zero, green kapag may halaga (earnings previews lang).
   */
  function setPreviewText(el, value) {
    if (!el) return;

    const formatted = formatMoneySafe(value);
    el.textContent = formatted;
    el.title = formatted; // tooltip para sa full value

    // Auto-shrink: kung mahaba, bawasan ang font-size
    const len = formatted.length;
    el.classList.remove('text-xs', 'text-[11px]', 'text-[10px]', 'text-[9px]');

    if (len <= 12) {
      el.classList.add('text-xs');
    } else if (len <= 15) {
      el.classList.add('text-[11px]');
    } else if (len <= 18) {
      el.classList.add('text-[10px]');
    } else {
      el.classList.add('text-[9px]');
    }

    // ✅ Muted kapag zero, green kapag may halaga
    if (el.classList.contains('payroll-preview')) {
      const isZero = (Number(value) || 0) === 0;
      el.classList.remove(...PREVIEW_ACTIVE, ...PREVIEW_MUTED);
      el.classList.add(...(isZero ? PREVIEW_MUTED : PREVIEW_ACTIVE));
    }
  }

function renderPreviews(result) {
  const earnings = result?.earnings || {};
  const deductions = result?.deductions || {};

  // ✅ 1. Dynamic na pag-render para sa Earnings 
  // (Base sa data-preview-key attribute sa Blade)
  panel.querySelectorAll('[data-preview-key]').forEach(el => {
    const key = el.dataset.previewKey;
    if (earnings[key] !== undefined) {
      setPreviewText(el, earnings[key]);
    }
  });

  // ✅ 2. Hardcoded na pag-render para sa Deductions 
  // (Kasi walang data-preview-key sa Blade mo para sa deductions)
  const deductionMap = {
    absent_ded: 'previewDaysAbsent',
    tardy_ded: 'previewLateHours',
    sss_ee: 'previewSSS',
    pagibig_ee: 'previewPagibig',
    philhealth_ee: 'previewPhilhealth',
    wtax: 'previewWithholdingTax'
  };

  Object.entries(deductionMap).forEach(([key, id]) => {
    const el = get(id);
    if (el && deductions[key] !== undefined) {
      setPreviewText(el, deductions[key]);
    }
  });
}
  function resetPreviews() {
    panel.querySelectorAll('[id^="preview"]').forEach(el => {
      setPreviewText(el, 0);
    });
  }

  function filterEmployees(input, list) {
    if (!input || !list) return;
    const query = input.value.trim().toLowerCase();
    list.querySelectorAll('[data-employee-name]').forEach(item => {
      const employeeName = (item.dataset.employeeName || '').toLowerCase();
      item.classList.toggle('hidden', !employeeName.includes(query));
    });
  }

  // ✅ View listeners: laging na-re-bind sa bawat initialize para hindi stale ang closure.
  view.dataset.payrollComputedListener = 'true';
  bindViewListener('payroll:computed', event => {
    renderPreviews(event.detail);
    otherDeductionManager?.render(event.detail);
    // ✅ Badge lang — hindi ginagalaw ang open/close
    syncPayrollGroups(panel);
  });

  view.dataset.payrollSavedRecordListener = 'true';
  bindViewListener('payroll:saved-record-loaded', event => {
    const { otherDeductions, empId, payroll } = event.detail || {};
    if (payroll) {
      computation?.setSwitchState({
        switchSss: payroll.deduct_sss ?? true,
        switchPagibig: payroll.deduct_pagibig ?? true,
        switchPhilhealth: payroll.deduct_philhealth ?? true,
        switchTax: payroll.deduct_tax ?? true
      });
    }
    otherDeductionManager?.renderSavedDeductions(otherDeductions, empId);
    persistState();
    // ✅ I-clamp lahat pagkatapos mag-load ng saved record
    clampAllNumberInputs(panel);
    // ✅ Buksan ang mga group na may laman
    syncPayrollGroups(panel, { autoOpen: true });
  });

  view.dataset.payrollSavedListener = 'true';
  bindViewListener('payroll:saved', event => {
    console.log('Payroll saved:', event.detail);
  });
  bindViewListener('payroll:refresh-employees', () => {
    view.dataset.employeesLoaded = 'false';
    loadEmployees();
  });

  if (!view.dataset.payrollTabsInitialized) {
    view.dataset.payrollTabsInitialized = 'true';
    pendingTab?.addEventListener('click', () => activatePayrollTab(pendingTab));
    doneTab?.addEventListener('click', () => activatePayrollTab(doneTab));
  }

  if (!view.dataset.payrollFormInitialized) {
    view.dataset.payrollFormInitialized = 'true';

    // ✅ INPUT event — hard clamp habang nagta-type (max only, min on blur/change)
    panel.addEventListener('input', event => {
      const target = event.target;
      if (target.matches('input[type="number"]')) {
        enforceMaxOnInput(target);
        // ✅ I-update ang "n filled" badge habang nagta-type
        syncPayrollGroups(panel);
      }
      if (target.matches('input[id], select[id], textarea[id]')) {
        persistState();
      }
    });

    // ✅ CHANGE event — clamp ulit pagkatapos ng final value (min + max)
    panel.addEventListener('change', event => {
      const target = event.target;
      if (target.matches('input[type="number"]')) {
        clampInputValue(target);
        syncPayrollGroups(panel);
      }
      if (target.matches('input, select, textarea')) {
        persistState();
      }
    });

    // ✅ ENTER = lipat sa susunod na number input (Shift+Enter = nakaraan).
    // Nilalaktawan ang disabled/readonly (hal. SSS/Tax na naka-check) at ang nakatagong field.
    // ✅ Sa PINAKAHULING field, ang Enter ay lilipat ang focus sa "Save Payroll" button.
    //    Pindutin ulit ang Enter para mag-save (dalawang hakbang para iwas aksidenteng save).
    panel.addEventListener('keydown', event => {
      if (event.key !== 'Enter' || event.isComposing) return;
      const target = event.target;
      if (!target.matches('input[type="number"]')) return;

      const fields = [...panel.querySelectorAll('input[type="number"]')]
        .filter(el => !el.disabled && !el.readOnly && el.offsetParent !== null);

      const index = fields.indexOf(target);
      if (index === -1) return;

      event.preventDefault();
      clampInputValue(target);

      const next = fields[index + (event.shiftKey ? -1 : 1)];
      if (next) {
        next.focus();
        next.select();
        return;
      }

      // Walang susunod na field: kung pasulong (hindi Shift) at nasa dulo na, pumunta sa Save button.
      if (!event.shiftKey) {
        const saveBtn = get('payrollSaveButton');
        if (saveBtn && !saveBtn.disabled) {
          saveBtn.focus();
        }
      }
    });

    // ✅ BLUR event — safety net para sa paste at iba pang edge cases (min + max)
    panel.addEventListener('blur', event => {
      if (event.target.matches('input[type="number"]')) {
        clampInputValue(event.target);
      }
    }, true);

    get('payrollRefreshButton')?.addEventListener('click', () => {
      window.location.reload();
    });

    // ✅ Expand all / Collapse all (Earnings groups)
    get('payrollExpandAllGroups')?.addEventListener('click', () => {
      panel.querySelectorAll('[data-payroll-group]').forEach(group => { group.open = true; });
    });

    get('payrollCollapseAllGroups')?.addEventListener('click', () => {
      panel.querySelectorAll('[data-payroll-group]').forEach(group => { group.open = false; });
    });

    // ============================================================
    // Generate Excel Report
    // ============================================================
    get('payrollGenerateReportButton')?.addEventListener('click', async () => {
      const activeClientId = String(view.dataset.clientId || '');
      const activePeriodId = String(view.dataset.periodId || '');

      if (!activeClientId || !activePeriodId) {
        Swal.fire({
          icon: 'warning',
          title: 'Missing Data',
          text: 'Please select a client and cutoff first.',
          ...swalTheme()
        });
        return;
      }

      // ✅ Iwas error 500: kailangan ng kahit isang Done payroll
      if (Number(view.dataset.doneCount || 0) === 0) {
        Swal.fire({
          icon: 'info',
          title: 'No Done Payroll',
          text: NO_DONE_PAYROLL_MESSAGE,
          ...swalTheme()
        });
        return;
      }

      const checkpoints = [
        { percent: 1, delay: 0, msg: 'Initializing...' },
        { percent: 25, delay: 400, msg: 'Loading payroll records...' },
        { percent: 50, delay: 900, msg: 'Processing employees...' },
        { percent: 75, delay: 1700, msg: 'Computing totals...' },
        { percent: 100, delay: 2600, msg: 'Finalizing file...' }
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
        }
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
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
          },
          credentials: 'same-origin'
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
          ...swalTheme()
        });
      } catch (error) {
        console.error('Report generation error:', error);
        clearAllTimeouts();
        Swal.close();
        Swal.fire({
          icon: error.noDonePayroll ? 'info' : 'error',
          title: error.noDonePayroll ? 'No Done Payroll' : 'Error',
          text: error.message || 'An error occurred while generating the report.',
          ...swalTheme()
        });
      }
    });

    // ============================================================
    // Generate Pay Slip
    // ============================================================
    get('payrollGeneratePayslipButton')?.addEventListener('click', async () => {
      const activeClientId = String(view.dataset.clientId || '');
      const activePeriodId = String(view.dataset.periodId || '');

      if (!activeClientId || !activePeriodId) {
        Swal.fire({
          icon: 'warning',
          title: 'Missing Data',
          text: 'Please select a client and cutoff first.',
          ...swalTheme()
        });
        return;
      }

      // ✅ Iwas error 500: kailangan ng kahit isang Done payroll
      if (Number(view.dataset.doneCount || 0) === 0) {
        Swal.fire({
          icon: 'info',
          title: 'No Done Payroll',
          text: NO_DONE_PAYROLL_MESSAGE,
          ...swalTheme()
        });
        return;
      }

      const checkpoints = [
        { percent: 1, delay: 0, msg: 'Initializing...' },
        { percent: 25, delay: 400, msg: 'Loading payroll records...' },
        { percent: 50, delay: 900, msg: 'Generating payslips...' },
        { percent: 75, delay: 1700, msg: 'Building PDF...' },
        { percent: 100, delay: 2600, msg: 'Finalizing file...' }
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
        }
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
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
          },
          credentials: 'same-origin'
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
          ...swalTheme()
        });
      } catch (error) {
        console.error('Payslip generation error:', error);
        clearAllTimeouts();
        Swal.close();
        Swal.fire({
          icon: error.noDonePayroll ? 'info' : 'error',
          title: error.noDonePayroll ? 'No Done Payroll' : 'Error',
          text: error.message || 'An error occurred while generating payslip.',
          ...swalTheme()
        });
      }
    });

    get('payrollEmployeeSearch')?.addEventListener('input', event => {
      filterEmployees(event.target, get('payrollPendingEmployees'));
    });

    get('payrollDoneSearch')?.addEventListener('input', event => {
      filterEmployees(event.target, get('payrollDoneEmployees'));
    });
  }

  // ✅ Save button.
  // Gumamit ng .onclick (hindi addEventListener) para laging pinakabagong
  // `computation` (at ang lock state nito) ang gamit kahit ilang beses i-initialize ang form.
  const saveButton = get('payrollSaveButton');
  if (saveButton) {
    saveButton.onclick = async () => {
      persistState();
      await computation.savePayroll();
    };
  }

  // ✅ Mark as Done / Reopen button.
  // Gumamit ng .onclick (hindi addEventListener) para laging pinakabagong
  // closure ang gamit kahit ilang beses i-initialize ang form.
  const cutoffButton = get('payrollCloseCutoffButton');
  if (cutoffButton) {
    cutoffButton.onclick = handleCutoffButtonClick;
  }

  activatePayrollTab(savedState?.activeTab === 'done' ? doneTab : pendingTab);
  refreshActionButtons();
  loadEmployees();

  // ✅ I-clamp lahat pagkatapos ng initial render
  clampAllNumberInputs(panel);
  // ✅ Badge + auto-open ng mga group na may restored value
  syncPayrollGroups(panel, { autoOpen: true });

  async function loadEmployees() {
    const pendingList = get('payrollPendingEmployees');
    const doneList = get('payrollDoneEmployees');
    const pendingCount = get('payrollPendingCount');
    const doneCount = get('payrollDoneCount');

    if (!pendingList || !doneList) return;

    if (!clientId || !periodId) {
      view.dataset.employeesLoaded = 'false';
      view.dataset.doneCount = '0';
      pendingList.textContent = 'Please select a client and cutoff first.';
      doneList.replaceChildren();
      if (pendingCount) pendingCount.textContent = '0';
      if (doneCount) doneCount.textContent = '0';
      refreshActionButtons();
      return;
    }

    const requestKey = `${clientId}:${periodId}`;
    if (view.dataset.employeesLoaded === 'true' && view.dataset.employeeRequestKey === requestKey) return;

    view.dataset.employeesLoaded = 'false';
    view.dataset.employeeRequestKey = requestKey;
    view.dataset.doneCount = '0';
    refreshActionButtons();

    const savedSelectedEmployeeId = view.dataset.selectedEmployeeId || '';

    pendingList.replaceChildren();
    doneList.replaceChildren();

    const loading = document.createElement('div');
    loading.className = 'p-3 text-sm text-gray-500 dark:text-gray-400';
    loading.textContent = 'Loading employees...';
    pendingList.appendChild(loading);
    doneList.appendChild(loading.cloneNode(true));

    if (pendingCount) pendingCount.textContent = '0';
    if (doneCount) doneCount.textContent = '0';

    // ✅ Habang naglo-load, i-disable muna ang Mark as Done
    const loadingButton = get('payrollCloseCutoffButton');
    if (loadingButton && view.dataset.cutoffClosed !== 'true') {
      loadingButton.disabled = true;
      loadingButton.title = 'Loading employees...';
    }

    try {
      const employeesUrl = view.dataset.employeesUrl;
      if (!employeesUrl) throw new Error('Employee API URL is missing.');

      const url = new URL(employeesUrl, window.location.origin);
      url.searchParams.set('client_id', clientId);
      url.searchParams.set('period_id', periodId);

      const response = await fetch(url.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin'
      });

      const result = await response.json();

      if (!response.ok) throw new Error(result.message || `Failed to load employees. HTTP ${response.status}`);
      if (view.dataset.clientId !== clientId || view.dataset.periodId !== periodId || view.dataset.employeeRequestKey !== requestKey) return;
      if (!result || !Array.isArray(result.pending) || !Array.isArray(result.done)) throw new Error('Invalid Pending/Done API response.');

      pendingList.replaceChildren();
      doneList.replaceChildren();

      if (pendingCount) pendingCount.textContent = String(result.pending_count ?? result.pending.length);
      if (doneCount) doneCount.textContent = String(result.done_count ?? result.done.length);

      // ✅ Bilang ng Done payroll — ginagamit ng Generate Report / Payslip buttons
      view.dataset.doneCount = String(result.done_count ?? result.done.length);

      // ✅ I-update ang Mark as Done button, status badge, at lock ng form
      updateCutoffControls({
        isClosed: Boolean(result.is_closed),
        pendingCount: Number(result.pending_count ?? result.pending.length),
        totalCount: Number(result.total_count ?? (result.pending.length + result.done.length))
      });

      function renderEmployee(employee, list, status) {
        const button = document.createElement('button');
        const name = [employee.last_name, employee.first_name, employee.middle_name].filter(Boolean).join(', ');

        button.type = 'button';
        button.dataset.employeeName = name;
        button.dataset.employeeId = String(employee.emp_id ?? '');
        button.dataset.payrollListStatus = status;
        button.className = ['w-full rounded-lg border border-transparent p-3', 'text-left transition hover:border-green-200 hover:bg-green-50', 'dark:hover:border-green-800 dark:hover:bg-green-900/20', 'cursor-pointer'].join(' ');

        const title = document.createElement('div');
        title.className = 'text-sm font-medium text-gray-800 dark:text-gray-200';
        title.textContent = name || 'Unnamed employee';

        const subtitle = document.createElement('div');
        subtitle.className = 'mt-1 text-xs text-gray-500 dark:text-gray-400';
        subtitle.textContent = `Employee ID: ${employee.emp_id ?? '—'}`;

        button.append(title, subtitle);

        button.addEventListener('click', async () => {
          computation.cancelComputation();
          const employeeId = String(employee.emp_id ?? '');
          const isNewEmployee = view.dataset.selectedEmployeeId !== employeeId;

          if (isNewEmployee) {
            panel.querySelectorAll('.payroll-number, .payroll-money').forEach(input => {
              input.value = '0';
              // ✅ I-clamp ang zero (safe)
              if (input.type === 'number') clampInputValue(input);
            });
            computation.resetForNewEmployee();
            computation.setSwitchState({ switchSss: true, switchPagibig: true, switchPhilhealth: true, switchTax: true });
            otherDeductionManager?.reset();
            resetPreviews();
          }

          view.dataset.selectedEmployeeId = employeeId;
          view.dataset.selectedEmployeeRates = JSON.stringify(employee.basic_rates || []);
          view.dataset.selectedPayrollStatus = status;

          // ✅ Payroll Status badge: Pending o Done
          setPayrollStatusBadge(status);

          // ✅ May napili nang employee → i-enable ang Save Payroll
          refreshActionButtons();

          if (get('payrollSidebarEmployee')) get('payrollSidebarEmployee').textContent = name || 'Unnamed employee';

          // ✅ Pangalan ng employee sa header ng collapsible na Employee Details
          if (get('payrollEmployeeDetailsLabel')) {
            get('payrollEmployeeDetailsLabel').textContent = name || 'Payroll and contract information';
          }

          panel.querySelectorAll('#payrollPendingEmployees button, #payrollDoneEmployees button').forEach(item => {
            item.classList.remove('border-green-300', 'bg-green-50', 'dark:bg-green-900/20');
          });
          button.classList.add('border-green-300', 'bg-green-50', 'dark:bg-green-900/20');

          persistState();

          if (status === 'pending') {
            payrollRetrieval.cancel();
            await computation.computePayroll();
            // ✅ I-clamp pagkatapos ng compute
            clampAllNumberInputs(panel);
            // ✅ Buksan ang mga group na may laman, isara ang wala
            syncPayrollGroups(panel, { autoOpen: true });
          } else {
            const record = await payrollRetrieval.load({ clientId, periodId, empId: employeeId });
            if (record) {
              computation.resetForNewEmployee();
              computation.setSwitchState({
                switchSss: record.deduct_sss ?? true,
                switchPagibig: record.deduct_pagibig ?? true,
                switchPhilhealth: record.deduct_philhealth ?? true,
                switchTax: record.deduct_tax ?? true
              });
              await computation.computePayroll();
              // ✅ I-clamp pagkatapos mag-load ng saved record
              clampAllNumberInputs(panel);
              // ✅ Buksan ang mga group na may laman, isara ang wala
              syncPayrollGroups(panel, { autoOpen: true });
            }
          }
        });

        list.appendChild(button);
      }

      function renderList(employees, list, status, message) {
        if (!employees.length) {
          const empty = document.createElement('div');
          empty.className = 'p-3 text-sm text-gray-500 dark:text-gray-400';
          empty.textContent = message;
          list.appendChild(empty);
          return;
        }
        employees.forEach(employee => {
          renderEmployee(employee, list, status);
        });
      }

      renderList(result.pending, pendingList, 'pending', 'No pending employees for this cutoff.');
      renderList(result.done, doneList, 'done', 'No completed payroll records for this cutoff.');

      filterEmployees(get('payrollEmployeeSearch'), pendingList);
      filterEmployees(get('payrollDoneSearch'), doneList);

      view.dataset.employeesLoaded = 'true';
      refreshActionButtons();

      if (savedSelectedEmployeeId) {
        activatePayrollTab(view.dataset.selectedPayrollStatus === 'done' ? doneTab : pendingTab);
        const selectedButton = [...panel.querySelectorAll('[data-employee-id]')].find(button => button.dataset.employeeId === savedSelectedEmployeeId);
        if (selectedButton) {
          selectedButton.click();
        } else {
          view.dataset.selectedEmployeeId = '';
          view.dataset.selectedEmployeeRates = '[]';
          view.dataset.selectedPayrollStatus = '';
          setPayrollStatusBadge('pending');
        }
      } else {
        view.dataset.selectedEmployeeId = '';
        view.dataset.selectedEmployeeRates = '[]';
        view.dataset.selectedPayrollStatus = '';
        setPayrollStatusBadge('pending');
      }

      // ✅ Final na state ng buttons pagkatapos ng restore/reset ng napiling employee
      refreshActionButtons();
    } catch (error) {
      if (view.dataset.employeeRequestKey !== requestKey) return;
      view.dataset.employeesLoaded = 'false';
      view.dataset.doneCount = '0';
      refreshActionButtons();
      pendingList.replaceChildren();
      doneList.replaceChildren();
      const message = document.createElement('div');
      message.className = 'p-3 text-sm text-red-600 dark:text-red-400';
      message.textContent = 'Unable to load employees. Please refresh and try again.';
      pendingList.appendChild(message);
      doneList.appendChild(message.cloneNode(true));
      console.error('Payroll employee loading error:', error);
    }
  }
}