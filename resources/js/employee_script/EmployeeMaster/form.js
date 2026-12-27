import Swal from 'sweetalert2';
import permissionManager from '../../components/permission-manager.js';

export function getFields(ctx) {
    if (!ctx.dom.form) return [];
    return Array.from(ctx.dom.form.querySelectorAll('[name]')).filter(field => field.name !== 'employeeSearch');
}

export function getField(ctx, name) {
    if (!ctx.dom.form || !name) return null;
    return ctx.dom.form.querySelector(`[name="${CSS.escape(name)}"]`);
}

export function getFormDataObject(ctx) {
    const data = {};
    ctx.getFields().forEach(field => {
        if (!field.name || field.name === 'profile_photo') return;
        if (field.type === 'radio') {
            if (field.checked) data[field.name] = field.value;
            else if (!(field.name in data)) data[field.name] = '';
            return;
        }
        if (field.type === 'checkbox') {
            data[field.name] = field.checked;
            return;
        }
        if (field.tagName === 'SELECT' && field.multiple) {
            data[field.name] = Array.from(field.selectedOptions).map(option => option.value);
            return;
        }
        data[field.name] = field.value;
    });
    return data;
}

export function setFieldValue(ctx, name, value) {
    if (!ctx.dom.form || !name) return;
    const fields = Array.from(ctx.dom.form.querySelectorAll(`[name="${CSS.escape(name)}"]`));
    if (!fields.length) return;

    const first = fields[0];

    if (first.type === 'radio') {
        fields.forEach(field => {
            field.checked = String(field.value) === String(value ?? '');
        });
        return;
    }
    if (first.type === 'checkbox') {
        first.checked = value === true || value === 1 || value === '1' || value === 'true';
        return;
    }
    if (first.tagName === 'SELECT' && first.multiple) {
        const values = Array.isArray(value) ? value.map(String) : [];
        Array.from(first.options).forEach(option => {
            option.selected = values.includes(option.value);
        });
        return;
    }

    let finalValue = value ?? '';

    if (first.type === 'date' && finalValue) {
        finalValue = String(finalValue).split('T')[0];
    }

    first.value = finalValue;
}

export function populateForm(ctx, employee) {
    if (!employee) return;

    const fields = [
        'emp_id','client_id','contact_no','nickname','last_name','first_name','middle_name','suffix_name',
        'birth_date','birth_place','citizenship','gender','civil_status','weight','height','religion',
        'house_no','street','barangay','district','city','town','contact','phone',
        'primary_education','secondary_education','college','degree','major','post_grad','course',
        'sss_no','philhealth_no','pagibig_no','tin_no',
        'employment_status','remarks','position','branch','department','date_hired','date_resigned',
        'start_contract','end_contract','rate_basis','month_no','hourly_rate','daily_rate','monthly_rate',
        'date_reg','date_prob','insurance_no','agency_fee','account_no','expanded_tax','allowance'
    ];

    fields.forEach(name => ctx.setFieldValue(name, employee[name]));

    ctx.populateClient(employee);
    ctx.state.currentEmployeeId = employee.emp_id ?? null;
    ctx.state.currentEmployeePayrollStatus = Number(employee.employee_status) === 1 ? 1 : 0;
    ctx.state.currentEmploymentStatus = String(employee.employment_status ?? '').trim().toUpperCase();
    ctx.state.originalProfilePhotoUrl = employee.profile_photo_url || null;
    if (ctx.dom.profileInput) ctx.dom.profileInput.value = '';
    if (ctx.dom.profilePreview) {
        if (employee.profile_photo_url) {
            ctx.dom.profilePreview.src = employee.profile_photo_url;
            ctx.dom.profilePreview.classList.remove('hidden');
        } else {
            ctx.dom.profilePreview.removeAttribute('src');
            ctx.dom.profilePreview.classList.add('hidden');
        }
    }
    ctx.updateEmployeeHeader(employee);
    ctx.saveOriginalData();
    ctx.updateCounter();
    ctx.updateRateFieldState();
    ctx.setFieldState(ctx.state.mode === 'edit' || ctx.state.mode === 'add');
}

export function updateEmployeeHeader(ctx, employee) {
    if (!ctx.dom.employeeSubtitle) return;
    if (!employee) {
        ctx.dom.employeeSubtitle.textContent = 'Employee: None selected';
        return;
    }
    const fullName = [employee.first_name, employee.middle_name, employee.last_name, employee.suffix_name]
        .filter(Boolean)
        .join(' ');
    ctx.dom.employeeSubtitle.textContent = `Employee: ${fullName || 'Unnamed Employee'}`;
}

export function clearForm(ctx) {
    if (!ctx.dom.form) return;
    ctx.dom.form.reset();
    ctx.getFields().forEach(field => {
        if (field.type === 'checkbox' || field.type === 'radio') field.checked = false;
        else if (field.type !== 'file' && !(field.tagName === 'SELECT' && field.multiple)) field.value = '';
        else if (field.tagName === 'SELECT' && field.multiple) Array.from(field.options).forEach(option => option.selected = false);
    });
    ctx.state.currentEmployeeId = null;
    ctx.state.currentEmployeePayrollStatus = 0;
    ctx.state.currentEmploymentStatus = '';
    ctx.state.originalData = ctx.getFormDataObject();
    ctx.state.originalClientDisplayName = '';
    ctx.state.currentClientDisplayName = '';
    ctx.state.currentClientPayrollConfig = null;
    ctx.state.originalClientPayrollConfig = null;
    ctx.clearClient();
    ctx.state.originalProfilePhotoUrl = null;
    if (ctx.dom.profileInput) ctx.dom.profileInput.value = '';
    if (ctx.dom.profilePreview) {
        ctx.dom.profilePreview.removeAttribute('src');
        ctx.dom.profilePreview.classList.add('hidden');
    }
    if (ctx.dom.employeeSubtitle) ctx.dom.employeeSubtitle.textContent = 'Employee: New Employee';
    ctx.clearComputedRates();
    ctx.clearEmploymentHistory();
    ctx.updateRateFieldState();
    ctx.setFieldState(ctx.state.mode === 'edit' || ctx.state.mode === 'add');
    ctx.updateCounter();
}

export function setFieldState(ctx, enabled) {
    ctx.getFields().forEach(field => {
        if (!field) return;
        const isCheckbox = field.type === 'checkbox';
        const isRadio = field.type === 'radio';
        const isSelect = field.tagName === 'SELECT';
        const isFile = field.type === 'file';
        const isHidden = field.type === 'hidden';
        const isEmployeeId = field.name === 'emp_id';
        const isClientId = field.name === 'client_id';
        const isRateField = ['rate_basis', 'hourly_rate', 'daily_rate', 'monthly_rate'].includes(field.name);

        field.classList.remove('cursor-text', 'cursor-pointer', 'cursor-not-allowed');

        if (isHidden || isClientId) {
            field.disabled = false;
            if ('readOnly' in field) field.readOnly = false;
            return;
        }
        if (isEmployeeId) {
            field.readOnly = true;
            field.disabled = false;
            field.classList.add('cursor-not-allowed', 'opacity-60');
            return;
        }
        if (isRateField) {
            if (isSelect) field.disabled = !enabled;
            else {
                field.disabled = false;
                if ('readOnly' in field) field.readOnly = !enabled;
            }
            field.classList.add(enabled ? 'cursor-pointer' : 'cursor-not-allowed');
            field.classList.toggle('opacity-60', !enabled);
            return;
        }
        if (isFile) {
            field.disabled = !enabled;
            field.classList.remove('opacity-60');
            field.classList.add('opacity-0');
            field.classList.add(enabled ? 'cursor-pointer' : 'cursor-not-allowed');
            return;
        }
        if (isCheckbox || isRadio || isSelect) {
            field.disabled = !enabled;
            field.classList.add(enabled ? 'cursor-pointer' : 'cursor-not-allowed');
            field.classList.toggle('opacity-60', !enabled);
            return;
        }
        if (field.tagName === 'INPUT' || field.tagName === 'TEXTAREA') {
            field.disabled = false;
            field.readOnly = !enabled;
            field.classList.add(enabled ? 'cursor-text' : 'cursor-not-allowed');
            field.classList.toggle('opacity-60', !enabled);
            return;
        }
        field.disabled = !enabled;
    });

    if (ctx.dom.clientInput) {
        ctx.dom.clientInput.classList.remove('cursor-text', 'cursor-pointer', 'cursor-not-allowed');
        ctx.dom.clientInput.disabled = !enabled;
        ctx.dom.clientInput.readOnly = !enabled;
        ctx.dom.clientInput.classList.toggle('opacity-60', !enabled);
        ctx.dom.clientInput.classList.add(enabled ? 'cursor-text' : 'cursor-not-allowed');
    }

    ctx.updateRateFieldState();
    if (!enabled) ctx.hideClientDropdown();
}

export function setSearchEnabled(ctx, enabled) {
    if (!ctx.dom.searchInput) return;
    ctx.dom.searchInput.classList.remove('cursor-text', 'cursor-pointer', 'cursor-not-allowed');
    ctx.dom.searchInput.disabled = !enabled;
    ctx.dom.searchInput.classList.toggle('opacity-60', !enabled);
    ctx.dom.searchInput.classList.add(enabled ? 'cursor-text' : 'cursor-not-allowed');
    if (!enabled) ctx.hideSearchResults();
}

export function setMode(ctx, newMode) {
    ctx.state.mode = newMode;
    if (newMode === 'view') {
        ctx.setFieldState(false);
        ctx.setSearchEnabled(true);
    } else if (newMode === 'edit') {
        ctx.setFieldState(true);
        ctx.setSearchEnabled(false);
    } else if (newMode === 'add') {
        ctx.setSearchEnabled(false);
        const employeeId = ctx.getField('emp_id');
        if (employeeId) {
            employeeId.value = '';
            employeeId.readOnly = true;
            employeeId.disabled = false;
            employeeId.classList.remove('cursor-text', 'cursor-pointer', 'cursor-not-allowed');
            employeeId.classList.add('cursor-not-allowed');
        }
        if (ctx.dom.rateBasisField) ctx.dom.rateBasisField.value = 'Daily';
        ctx.clearComputedRates();
        ctx.setFieldState(true);
    }
    ctx.updateButtons();
    ctx.updateNavigationButtons();
}

export function updateButtons(ctx) {
    // 🆕 Permission-aware button visibility
    const canCreate = permissionManager.can('employee-master.create');
    const canUpdate = permissionManager.can('employee-master.update');

    const setButtonVisible = (button, visible) => {
        if (!button) return;
        button.classList.toggle('hidden', !visible);
        button.classList.toggle('inline-flex', visible);
    };

    if (ctx.state.mode === 'view') {
        setButtonVisible(ctx.dom.formAddButton, canCreate);
        if (canCreate) {
            ctx.dom.formAddButton?.removeAttribute('disabled');
        }

        setButtonVisible(ctx.dom.editButton, canUpdate);
        if (canUpdate && ctx.dom.editButton) {
            const hasEmployee = Boolean(ctx.state.currentEmployeeId);
            ctx.dom.editButton.disabled = !hasEmployee;
            ctx.dom.editButton.classList.toggle('opacity-50', !hasEmployee);
            ctx.dom.editButton.classList.toggle('cursor-not-allowed', !hasEmployee);
            ctx.dom.editButton.classList.toggle('cursor-pointer', hasEmployee);
        }

        setButtonVisible(ctx.dom.saveButton, false);
        setButtonVisible(ctx.dom.cancelButton, false);
        ctx.updatePayrollSwitch();
        return;
    }

    // Edit/Add mode — Save/Cancel always shown (user already entered mode)
    setButtonVisible(ctx.dom.formAddButton, false);
    setButtonVisible(ctx.dom.editButton, false);
    setButtonVisible(ctx.dom.saveButton, true);
    setButtonVisible(ctx.dom.cancelButton, true);
    ctx.updatePayrollSwitch();
}

const INACTIVE_EMPLOYMENT_STATUSES = ['T', 'W', 'X', 'Y', 'Z'];

export function updatePayrollSwitch(ctx) {
    const wrapper = ctx.dom.payrollSwitchWrapper;
    const toggle = ctx.dom.payrollSwitch;
    const knob = ctx.dom.payrollSwitchKnob;
    const label = ctx.dom.payrollSwitchLabel;

    if (!wrapper || !toggle) return;

    const statusCode = String(ctx.state.currentEmploymentStatus ?? '').trim().toUpperCase();
    const isEligibleStatus = statusCode !== '' && !INACTIVE_EMPLOYMENT_STATUSES.includes(statusCode);
    const shouldShow = ctx.state.mode === 'view' && Boolean(ctx.state.currentEmployeeId) && isEligibleStatus;

    wrapper.classList.toggle('hidden', !shouldShow);
    wrapper.classList.toggle('inline-flex', shouldShow);

    if (!shouldShow) return;

    const isEnrolled = Number(ctx.state.currentEmployeePayrollStatus) === 1;
    const canUpdate = permissionManager.can('employee-master.update');

    toggle.setAttribute('aria-checked', isEnrolled ? 'true' : 'false');
    toggle.disabled = !canUpdate;

    toggle.classList.toggle('bg-green-600', isEnrolled);
    toggle.classList.toggle('bg-gray-300', !isEnrolled);
    toggle.classList.toggle('dark:bg-gray-600', !isEnrolled);

    if (knob) {
        knob.classList.toggle('translate-x-6', isEnrolled);
        knob.classList.toggle('translate-x-1', !isEnrolled);
    }

    if (label) {
        label.textContent = isEnrolled ? 'Enrolled' : 'Unenrolled';
        label.classList.toggle('text-green-600', isEnrolled);
        label.classList.toggle('dark:text-green-400', isEnrolled);
        label.classList.toggle('text-gray-500', !isEnrolled);
        label.classList.toggle('dark:text-gray-400', !isEnrolled);
    }
}

export function updateCounter(ctx) {
    if (!ctx.dom.employeeCounter) return;
    if (ctx.state.searchItems.length === 0 || ctx.state.currentSearchIndex < 0) {
        ctx.dom.employeeCounter.textContent = ctx.state.searchItems.length > 0 ? `0 of ${ctx.state.searchItems.length}` : '0 of 0';
        ctx.updateNavigationButtons();
        return;
    }
    ctx.dom.employeeCounter.textContent = `${ctx.state.currentSearchIndex + 1} of ${ctx.state.searchItems.length}`;
    ctx.updateNavigationButtons();
}

export function updateNavigationButtons(ctx) {
    const hasSelection = ctx.state.mode === 'view' && ctx.state.currentSearchIndex >= 0 && ctx.state.searchItems.length > 0;
    const canPrevious = hasSelection && ctx.state.currentSearchIndex > 0;
    const canNext = hasSelection && ctx.state.currentSearchIndex < ctx.state.searchItems.length - 1;
    if (ctx.dom.previousButton) {
        ctx.dom.previousButton.disabled = !canPrevious;
        ctx.dom.previousButton.classList.toggle('opacity-50', !canPrevious);
        ctx.dom.previousButton.classList.toggle('cursor-not-allowed', !canPrevious);
        ctx.dom.previousButton.classList.toggle('cursor-pointer', canPrevious);
    }
    if (ctx.dom.nextButton) {
        ctx.dom.nextButton.disabled = !canNext;
        ctx.dom.nextButton.classList.toggle('opacity-50', !canNext);
        ctx.dom.nextButton.classList.toggle('cursor-not-allowed', !canNext);
        ctx.dom.nextButton.classList.toggle('cursor-pointer', canNext);
    }
}

export function saveOriginalData(ctx) {
    ctx.state.originalData = ctx.getFormDataObject();
    ctx.state.originalClientDisplayName = ctx.state.currentClientDisplayName;
    ctx.state.originalClientPayrollConfig = ctx.state.currentClientPayrollConfig
        ? { ...ctx.state.currentClientPayrollConfig }
        : null;
}

export function restoreOriginalData(ctx) {
    Object.entries(ctx.state.originalData ?? {}).forEach(([key, value]) => ctx.setFieldValue(key, value));
    ctx.state.currentClientPayrollConfig = ctx.state.originalClientPayrollConfig
        ? { ...ctx.state.originalClientPayrollConfig }
        : null;
    ctx.updateClientDisplay(ctx.state.originalClientDisplayName);
    if (ctx.dom.profilePreview) {
        if (ctx.state.originalProfilePhotoUrl) {
            ctx.dom.profilePreview.src = ctx.state.originalProfilePhotoUrl;
            ctx.dom.profilePreview.classList.remove('hidden');
        } else {
            ctx.dom.profilePreview.removeAttribute('src');
            ctx.dom.profilePreview.classList.add('hidden');
        }
    }
    ctx.updateRateFieldState();
}

export function hasChanges(ctx) {
    const currentData = ctx.getFormDataObject();
    const originalData = ctx.state.originalData ?? {};
    const fieldsChanged = Object.keys({ ...originalData, ...currentData })
        .some(key => JSON.stringify(originalData[key] ?? '') !== JSON.stringify(currentData[key] ?? ''));
    const clientChanged = (ctx.state.originalClientDisplayName ?? '') !== (ctx.state.currentClientDisplayName ?? '');
    const originalPayroll = JSON.stringify(ctx.state.originalClientPayrollConfig ?? null);
    const currentPayroll = JSON.stringify(ctx.state.currentClientPayrollConfig ?? null);
    const payrollChanged = originalPayroll !== currentPayroll;
    const photoChanged = Boolean(ctx.dom.profileInput?.files?.length);
    return fieldsChanged || clientChanged || payrollChanged || photoChanged;
}

export async function confirmCancel(ctx) {
    if (!ctx.hasChanges()) return true;
    const result = await Swal.fire({
        icon: 'question',
        title: 'Discard Changes?',
        text: 'Any unsaved changes will be lost.',
        showCancelButton: true,
        confirmButtonText: 'Yes, Discard',
        cancelButtonText: 'Continue Editing',
        confirmButtonColor: '#dc2626'
    });
    return result.isConfirmed;
}

function formatHistoryDate(value) {
    if (!value) return '—';
    const raw = String(value).split('T')[0];
    const [year, month, day] = raw.split('-');
    if (!year || !month || !day) return raw;
    return `${month}/${day}/${year}`;
}

export function clearEmploymentHistory(ctx) {
    ctx.state.historyPage = 1;
    ctx.state.historyLastPage = 1;
    ctx.state.historyTotal = 0;

    if (ctx.dom.historyTableBody) {
        ctx.dom.historyTableBody.innerHTML = `
            <tr>
                <td colspan="6" class="px-4 py-10 text-center">
                    <i class="fa-solid fa-inbox mb-2 block text-3xl text-gray-300"></i>No employment history records found.
                </td>
            </tr>
        `;
    }

    if (ctx.dom.historyPagination) {
        ctx.dom.historyPagination.innerHTML = '';
    }
}

export function renderEmploymentHistory(ctx, histories = []) {
    const tbody = ctx.dom.historyTableBody;
    if (!tbody) return;

    if (!Array.isArray(histories) || histories.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="px-4 py-10 text-center">
                    <i class="fa-solid fa-inbox mb-2 block text-3xl text-gray-300"></i>No employment history records found.
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = histories.map(item => `
        <tr class="hover:bg-gray-50 dark:hover:bg-gray-600/40 transition-colors">
            <td class="px-4 py-3 font-medium text-gray-800 dark:text-gray-100">${ctx.escapeHtml(item.client_name || '—')}</td>
            <td class="px-4 py-3">${ctx.escapeHtml(item.position || '—')}</td>
            <td class="px-4 py-3 tabular-nums">${ctx.escapeHtml(formatHistoryDate(item.start_contract))}</td>
            <td class="px-4 py-3 tabular-nums">${ctx.escapeHtml(formatHistoryDate(item.end_contract))}</td>
            <td class="px-4 py-3">${ctx.escapeHtml(item.entry_by_name || '—')}</td>
            <td class="px-4 py-3 whitespace-nowrap tabular-nums">${ctx.escapeHtml(item.created_at_formatted || '—')}</td>
        </tr>
    `).join('');
}

export function renderEmploymentHistoryPagination(ctx, pagination = {}) {
    const container = ctx.dom.historyPagination;
    if (!container) return;

    const currentPage = Number(pagination.current_page || 1);
    const lastPage = Number(pagination.last_page || 1);
    const total = Number(pagination.total || 0);
    const from = Number(pagination.from || 0);
    const to = Number(pagination.to || 0);

    ctx.state.historyPage = currentPage;
    ctx.state.historyLastPage = lastPage;
    ctx.state.historyTotal = total;

    if (total <= 0) {
        container.innerHTML = '';
        return;
    }

    const pages = [];
    if (lastPage <= 7) {
        for (let page = 1; page <= lastPage; page++) pages.push(page);
    } else {
        pages.push(1);
        if (currentPage > 4) pages.push('...');
        const startPage = Math.max(2, currentPage - 2);
        const endPage = Math.min(lastPage - 1, currentPage + 2);
        for (let page = startPage; page <= endPage; page++) pages.push(page);
        if (currentPage < lastPage - 3) pages.push('...');
        pages.push(lastPage);
    }

    container.innerHTML = `
        <div class="text-xs text-gray-500 dark:text-gray-400">
            Showing <span class="font-semibold text-gray-700 dark:text-gray-200">${from}</span>
            to <span class="font-semibold text-gray-700 dark:text-gray-200">${to}</span>
            of <span class="font-semibold text-gray-700 dark:text-gray-200">${total}</span>
            records
        </div>
        <div class="flex items-center gap-1">
            <button type="button" class="history-pagination-button inline-flex items-center justify-center w-8 h-8 border border-gray-300 dark:border-gray-500 rounded-lg text-gray-600 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 transition-colors ${currentPage <= 1 ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'}" data-page="${currentPage - 1}" ${currentPage <= 1 ? 'disabled' : ''} aria-label="Previous history page">
                <i class="fa-solid fa-chevron-left text-xs"></i>
            </button>
            ${pages.map(page => {
                if (page === '...') {
                    return '<span class="inline-flex items-center justify-center w-8 h-8 text-xs text-gray-400 dark:text-gray-500">...</span>';
                }
                const isActive = page === currentPage;
                return `
                    <button type="button" class="history-pagination-button inline-flex items-center justify-center w-8 h-8 rounded-lg text-xs font-medium transition-colors ${isActive ? 'bg-green-600 text-white cursor-default' : 'border border-gray-300 dark:border-gray-500 text-gray-600 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 cursor-pointer'}" data-page="${page}" ${isActive ? 'disabled' : ''} aria-label="Go to history page ${page}">
                        ${page}
                    </button>
                `;
            }).join('')}
            <button type="button" class="history-pagination-button inline-flex items-center justify-center w-8 h-8 border border-gray-300 dark:border-gray-500 rounded-lg text-gray-600 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-600 transition-colors ${currentPage >= lastPage ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'}" data-page="${currentPage + 1}" ${currentPage >= lastPage ? 'disabled' : ''} aria-label="Next history page">
                <i class="fa-solid fa-chevron-right text-xs"></i>
            </button>
        </div>
    `;

    container.querySelectorAll('.history-pagination-button').forEach(button => {
        button.addEventListener('click', event => {
            event.preventDefault();
            const targetPage = Number(button.dataset.page);
            if (!targetPage || targetPage < 1 || targetPage > lastPage || targetPage === currentPage) {
                return;
            }
            if (ctx.state.currentEmployeeId) {
                ctx.loadEmploymentHistory(ctx.state.currentEmployeeId, targetPage);
            }
        });
    });
}