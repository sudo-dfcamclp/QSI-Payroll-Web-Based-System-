import Swal from 'sweetalert2';
import { API } from './config.js';
import permissionManager from '../../components/permission-manager.js';

export async function saveEmployee(ctx) {
    // 🆕 Permission guard
    const permKey = ctx.state.mode === 'add'
        ? 'employee-master.create'
        : 'employee-master.update';

    if (!permissionManager.can(permKey)) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to save employees.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    const firstName = ctx.getField('first_name')?.value.trim();
    const lastName = ctx.getField('last_name')?.value.trim();

    if (!firstName || !lastName) {
        await Swal.fire({
            icon: 'warning',
            title: 'Required Fields',
            text: 'First Name and Last Name are required.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    const isNew = ctx.state.mode === 'add';

    if (!ctx.getField('client_id')?.value) {
        await Swal.fire({
            icon: 'warning',
            title: 'Company Required',
            text: 'Please assign a company with payroll configuration before entering a rate.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    if (!ctx.dom.dailyRateField?.value) {
        await Swal.fire({
            icon: 'warning',
            title: 'Daily Rate Required',
            text: 'Please enter the Daily Rate.',
            confirmButtonColor: '#0a5d3c'
        });
        ctx.dom.dailyRateField?.focus();
        return;
    }

    if (!ctx.calculateRates(true)) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    if (!csrfToken) {
        await Swal.fire({
            icon: 'error',
            title: 'Security Token Missing',
            text: 'CSRF token was not found. Please refresh the page.'
        });
        return;
    }

    const confirmation = await Swal.fire({
        icon: 'question',
        title: isNew ? 'Add Employee?' : 'Save Changes?',
        text: isNew ? 'The new employee record will be created.' : 'The employee information will be updated.',
        showCancelButton: true,
        confirmButtonText: isNew ? 'Add Employee' : 'Save Changes',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        confirmButtonColor: '#0a5d3c'
    });

    if (!confirmation.isConfirmed) {
        return;
    }

    try {
        const employeeId = ctx.state.currentEmployeeId;
        const url = isNew ? API.store : API.update(employeeId);

        const formData = ctx.buildFormData();

        const rateBasis = ctx.dom.rateBasisField?.value || '';
        formData.set('rate_basis', rateBasis);

        if (!rateBasis) {
            await Swal.fire({
                icon: 'warning',
                title: 'Rate Basis Required',
                text: 'Please select a Rate Basis.',
                confirmButtonColor: '#0a5d3c'
            });
            ctx.dom.rateBasisField?.focus();
            return;
        }

        if (!isNew) {
            formData.append('_method', 'PUT');
        }

        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: formData
        });

        const result = await response.json();

        if (!response.ok) {
            if (response.status === 422 && result.errors) {
                const messages = Object.values(result.errors).flat().join('\n');
                throw new Error(messages);
            }
            throw new Error(result.message || 'Unable to save employee.');
        }

        const employee = result.data || result.employee || result;

        // Cache busting para hindi lumang image ang i-load
        if (employee.profile_photo_url) {
            employee.profile_photo_url = employee.profile_photo_url + '?t=' + Date.now();
        }

        // Explicit preview update bago i-populate
        if (ctx.dom.profilePreview && employee.profile_photo_url) {
            ctx.dom.profilePreview.src = employee.profile_photo_url;
            ctx.dom.profilePreview.classList.remove('hidden');
        }

        ctx.populateForm(employee);
        ctx.state.previousEmployeeId = null;
        ctx.setMode('view');
        ctx.saveOriginalData();
        await ctx.loadEmploymentHistory(employee.emp_id, 1);

        if (isNew) {
            ctx.state.searchItems = [employee];
            ctx.state.currentSearchIndex = 0;
        } else {
            const existingIndex = ctx.state.searchItems.findIndex(
                item => String(item.emp_id) === String(employee.emp_id)
            );

            if (existingIndex >= 0) {
                ctx.state.searchItems[existingIndex] = employee;
                ctx.state.currentSearchIndex = existingIndex;
            }
        }

        if (ctx.dom.searchInput) {
            ctx.dom.searchInput.value = ctx.getEmployeeDisplayName(employee);
        }

        ctx.hideSearchResults();
        ctx.updateCounter();

        await Swal.fire({
            icon: 'success',
            title: isNew ? 'Employee Added' : 'Employee Updated',
            text: isNew ? 'Employee record added successfully.' : 'Employee record updated successfully.',
            timer: 1800,
            showConfirmButton: false
        });

        ctx.showListingView();

        const listSearch = ctx.dom.employeeListSearch?.value || '';
        await ctx.loadEmployeeList(listSearch, ctx.state.employeeListPage);
    } catch (error) {
        console.error('Employee save error:', error);

        await Swal.fire({
            icon: 'error',
            title: 'Save Failed',
            text: error.message || 'Unable to save employee information.'
        });
    }
}

export async function startAdd(ctx) {
    // 🆕 Permission guard
    if (!permissionManager.can('employee-master.create')) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to add employees.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    const previousEmployeeId = ctx.state.currentEmployeeId;

    ctx.clearForm();
    ctx.state.previousEmployeeId = previousEmployeeId;
    ctx.state.searchItems = [];
    ctx.state.currentSearchIndex = -1;
    ctx.state.highlightedIndex = -1;

    if (ctx.dom.searchInput) {
        ctx.dom.searchInput.value = '';
    }

    ctx.hideSearchResults();
    ctx.showFormView();
    ctx.setMode('add');
    ctx.getField('first_name')?.focus({ preventScroll: true });
}

export async function startEdit(ctx) {
    // 🆕 Permission guard
    if (!permissionManager.can('employee-master.update')) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to edit employees.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    if (!ctx.state.currentEmployeeId) {
        return;
    }

    ctx.state.originalData = ctx.getFormDataObject();
    ctx.state.originalClientDisplayName = ctx.state.currentClientDisplayName;
    ctx.state.originalClientPayrollConfig = ctx.state.currentClientPayrollConfig
        ? { ...ctx.state.currentClientPayrollConfig }
        : null;
    ctx.setMode('edit');
}

export async function cancelAction(ctx) {
    const confirmed = await ctx.confirmCancel();
    if (!confirmed) return;

    if (ctx.state.mode === 'edit' && ctx.state.currentEmployeeId) {
        ctx.restoreOriginalData();
        if (ctx.dom.profileInput) ctx.dom.profileInput.value = '';
        ctx.setMode('view');
        ctx.saveOriginalData();
        return;
    }

    if (ctx.state.mode === 'add' && ctx.state.previousEmployeeId) {
        const previousId = ctx.state.previousEmployeeId;
        ctx.state.previousEmployeeId = null;
        await ctx.loadEmployee(previousId);

        if (ctx.dom.searchInput) {
            ctx.dom.searchInput.value = ctx.getEmployeeDisplayName({
                first_name: ctx.getField('first_name')?.value,
                middle_name: ctx.getField('middle_name')?.value,
                last_name: ctx.getField('last_name')?.value,
                suffix_name: ctx.getField('suffix_name')?.value
            });
        }
        return;
    }

    ctx.state.previousEmployeeId = null;
    ctx.clearForm();
    ctx.state.searchItems = [];
    ctx.state.currentSearchIndex = -1;
    ctx.state.highlightedIndex = -1;

    if (ctx.dom.searchInput) {
        ctx.dom.searchInput.value = '';
    }

    ctx.hideSearchResults();
    ctx.setMode('view');
    ctx.saveOriginalData();
}

export async function handleBackToList(ctx, event) {
    event?.preventDefault();
    event?.stopPropagation();

    if (ctx.state.mode === 'edit' || ctx.state.mode === 'add') {
        const confirmed = await ctx.confirmCancel();
        if (!confirmed) return;
    }

    ctx.state.previousEmployeeId = null;
    ctx.clearForm();
    ctx.state.searchItems = [];
    ctx.state.currentSearchIndex = -1;
    ctx.state.highlightedIndex = -1;

    if (ctx.dom.searchInput) {
        ctx.dom.searchInput.value = '';
    }

    ctx.hideSearchResults();
    ctx.setMode('view');
    ctx.saveOriginalData();
    ctx.showListingView();

    await ctx.loadEmployeeList('', 1);
}

const ACTIVE_PILL_CLASSES = [
    'bg-green-100',
    'text-green-700',
    'dark:bg-green-900/40',
    'dark:text-green-300',
    'font-semibold'
];

const INACTIVE_PILL_CLASSES = [
    'text-gray-600',
    'dark:text-gray-300',
    'font-medium'
];

export function setActiveSectionPill(ctx, sectionId) {
    const nav = ctx.dom.sectionNav;
    if (!nav || !sectionId) return;

    nav.querySelectorAll('button[data-section]').forEach(button => {
        const isActive = button.dataset.section === sectionId;
        button.classList.remove(...ACTIVE_PILL_CLASSES, ...INACTIVE_PILL_CLASSES);
        button.classList.add(...(isActive ? ACTIVE_PILL_CLASSES : INACTIVE_PILL_CLASSES));

        if (isActive) {
            button.setAttribute('aria-current', 'true');
            button.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        } else {
            button.removeAttribute('aria-current');
        }
    });
}

export function initSectionNavigation(ctx) {
    const nav = ctx.dom.sectionNav;
    if (!nav || nav.dataset.sectionNavInitialized === 'true') return;

    nav.dataset.sectionNavInitialized = 'true';

    let scrollLockTimer = null;
    let isManualScrolling = false;

    const buttons = Array.from(nav.querySelectorAll('button[data-section]'));
    const sections = buttons
        .map(button => ctx.panel.querySelector(`#${CSS.escape(button.dataset.section)}`))
        .filter(Boolean);

    nav.addEventListener('click', event => {
        const button = event.target.closest('button[data-section]');
        if (!button) return;

        const sectionId = button.dataset.section;
        const target = ctx.panel.querySelector(`#${CSS.escape(sectionId)}`);
        if (!target) return;

        isManualScrolling = true;
        clearTimeout(scrollLockTimer);
        scrollLockTimer = setTimeout(() => {
            isManualScrolling = false;
        }, 650);

        ctx.setActiveSectionPill(sectionId);
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    if ('IntersectionObserver' in window && sections.length > 0) {
        const observer = new IntersectionObserver(
            entries => {
                if (isManualScrolling) return;
                if (ctx.dom.formView?.classList.contains('hidden')) return;

                const visible = entries
                    .filter(entry => entry.isIntersecting)
                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);

                if (visible.length > 0) {
                    ctx.setActiveSectionPill(visible[0].target.id);
                }
            },
            {
                root: null,
                rootMargin: '-180px 0px -55% 0px',
                threshold: 0
            }
        );

        sections.forEach(section => observer.observe(section));
    }

    if (buttons.length > 0) {
        ctx.setActiveSectionPill(buttons[0].dataset.section);
    }
}

export async function togglePayrollEnrollment(ctx) {
    if (!permissionManager.can('employee-master.update')) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to update payroll enrollment.',
            confirmButtonColor: '#0a5d3c'
        });
        return;
    }

    const employeeId = ctx.state.currentEmployeeId;
    if (!employeeId || ctx.state.mode !== 'view') {
        return;
    }

    const currentStatus = Number(ctx.state.currentEmployeePayrollStatus) === 1 ? 1 : 0;
    const nextStatus = currentStatus === 1 ? 0 : 1;
    const isEnrolling = nextStatus === 1;
    const isDarkMode = document.documentElement.classList.contains('dark');

    const confirmation = await Swal.fire({
        icon: 'question',
        title: isEnrolling ? 'Enroll in Payroll?' : 'Unenroll from Payroll?',
        text: isEnrolling
            ? 'This employee will be included in payroll processing.'
            : 'This employee will be excluded from payroll processing.',
        showCancelButton: true,
        confirmButtonText: isEnrolling ? 'Yes, Enroll' : 'Yes, Unenroll',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        confirmButtonColor: isEnrolling ? '#0a5d3c' : '#dc2626',
        background: isDarkMode ? '#374151' : '#ffffff',
        color: isDarkMode ? '#f9fafb' : '#1f2937'
    });

    if (!confirmation.isConfirmed) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!csrfToken) {
        await Swal.fire({
            icon: 'error',
            title: 'Security Token Missing',
            text: 'CSRF token was not found. Please refresh the page.'
        });
        return;
    }

    if (ctx.dom.payrollSwitch) {
        ctx.dom.payrollSwitch.disabled = true;
    }

    try {
        const response = await fetch(API.payrollEnrollment(employeeId), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify({ employee_status: nextStatus })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            const validationMsg = result?.errors
                ? Object.values(result.errors).flat().join('\n')
                : null;
            throw new Error(validationMsg || result?.message || 'Unable to update payroll enrollment.');
        }

        ctx.state.currentEmployeePayrollStatus = Number(result.employee_status) === 1 ? 1 : 0;
        ctx.updatePayrollSwitch();

        await Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: result.message || (isEnrolling ? 'Employee enrolled in payroll.' : 'Employee unenrolled from payroll.'),
            showConfirmButton: false,
            timer: 2000,
            timerProgressBar: true,
            background: isDarkMode ? '#374151' : '#ffffff',
            color: isDarkMode ? '#f9fafb' : '#1f2937'
        });
    } catch (error) {
        console.error('Payroll enrollment toggle error:', error);
        ctx.updatePayrollSwitch();

        await Swal.fire({
            icon: 'error',
            title: 'Update Failed',
            text: error.message || 'Unable to update payroll enrollment.',
            confirmButtonColor: '#0a5d3c',
            background: isDarkMode ? '#374151' : '#ffffff',
            color: isDarkMode ? '#f9fafb' : '#1f2937'
        });
    }
}