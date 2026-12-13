// addmodal.js
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import { contributionService } from './contributionservice.js';
import permissionManager from '../../components/permission-manager.js';

const DARK  = { bg: '#1f2937', fg: '#f3f4f6' }; // gray-800 / gray-100
const LIGHT = { bg: '#ffffff', fg: '#1f2937' }; // white / gray-800

function isDark() {
    return document.documentElement.classList.contains('dark');
}

/**
 * Shared SweetAlert2 theme (dark-mode aware).
 * Exported so forms (sss-form.js, pagibig-form.js, etc.) can reuse it
 * for their own custom dialogs (e.g. delete confirmations).
 */
export function swalTheme() {
    const d = isDark();
    return {
        background: d ? DARK.bg : LIGHT.bg,
        color: d ? DARK.fg : LIGHT.fg,
        customClass: {
            popup: 'dark:bg-gray-700 dark:text-gray-100 rounded-xl',
            title: 'text-base font-semibold text-gray-800 dark:text-gray-100',
            htmlContainer: 'text-sm',
        },
    };
}

/* ================================================================== */
/* 1) Bracket modal — SSS / Pag-IBIG / PhilHealth / Tax               */
/* ================================================================== */
/**
 * @param {Object}   opts
 * @param {string}   opts.type        - 'sss' | 'pagibig' | 'philhealth' | 'tax'
 * @param {Array}    opts.fields      - [{ key, label, type, required, step, min, max, default, options }]
 * @param {Function} [opts.validate]  - (payload) => string[]
 * @param {Function} [opts.onSaved]   - callback after successful save
 * @param {'create'|'edit'} [opts.mode='create']
 * @param {number|string}   [opts.id]         - required when mode === 'edit'
 * @param {Object}          [opts.initialData]- current row values for edit
 * @param {string}          [opts.label]  - display name (e.g. 'Tax Rate'); default: '<TYPE> Bracket'
 */
export async function openAddBracketModal({
    type,
    fields,
    validate,
    onSaved,
    mode = 'create',
    id = null,
    initialData = null,
    label = null,
}) {
    // 🆕 Permission guard — create OR update depending on mode
    const permKey = mode === 'edit'
        ? 'payroll-config.update'
        : 'payroll-config.create';

    if (!permissionManager.can(permKey)) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: mode === 'edit'
                ? 'You do not have permission to edit payroll configuration.'
                : 'You do not have permission to add payroll configuration.',
            confirmButtonColor: '#dc2626',
            ...swalTheme(),
        });
        return;
    }

    const isEdit = mode === 'edit';
    const titleName = label ?? `${type.toUpperCase()} Bracket`;
    const toastName = label ?? `${type.toUpperCase()} bracket`;

    // Merge initialData into field defaults for rendering
    const effectiveFields = fields.map(f => ({
        ...f,
        default: resolveDefault(f, initialData),
    }));

    const html = `
        <div class="grid grid-cols-2 gap-3 text-left max-h-[60vh] overflow-y-auto pr-1
                    scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100
                    dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
            ${effectiveFields.map(f => `
                <label class="flex flex-col gap-1">
                    <span class="text-xs font-medium text-gray-600 dark:text-gray-300">
                        ${f.label}${f.required ? ' <span class="text-red-500">*</span>' : ''}
                    </span>
                    ${renderInput(f)}
                </label>
            `).join('')}
        </div>
    `;

    const result = await Swal.fire({
        title: isEdit
            ? `Edit ${titleName}`
            : `Add ${titleName}`,
        html,
        width: 720,
        showCancelButton: true,
        confirmButtonText: isEdit ? `Update ${label ?? 'Bracket'}` : `Save ${label ?? 'Bracket'}`,
        confirmButtonColor: isEdit ? '#2563eb' : '#16a34a', // blue for edit
        cancelButtonColor: '#6b7280',
        focusConfirm: false,
        didOpen: applyInputClasses,
        preConfirm: () => {
            const payload = {};
            const errors = [];

            for (const f of fields) {
                const el = document.getElementById(`ab_${f.key}`);
                if (!el) continue;

                // Checkbox — read .checked directly
                if (f.type === 'checkbox') {
                    payload[f.key] = el.checked;
                    continue;
                }

                const raw = el.value?.trim();
                if (f.required && !raw) {
                    errors.push(`${f.label} is required.`);
                    continue;
                }
                if (!raw) {
                    payload[f.key] = null;
                    continue;
                }

                if (f.type === 'number') {
                    const num = Number(raw);
                    if (Number.isNaN(num)) {
                        errors.push(`${f.label} must be a number.`);
                    } else if (f.min != null && num < f.min) {
                        errors.push(`${f.label} must be ≥ ${f.min}.`);
                    } else if (f.max != null && num > f.max) {
                        errors.push(`${f.label} must be ≤ ${f.max}.`);
                    } else {
                        payload[f.key] = num;
                    }
                } else {
                    payload[f.key] = raw;
                }
            }

            if (validate) errors.push(...validate(payload));

            if (errors.length) {
                Swal.showValidationMessage(errors.map(escapeHtml).join('<br>'));
                return false;
            }
            return payload;
        },
        ...swalTheme(),
    });

    if (!result.isConfirmed || !result.value) return;

    try {
        if (isEdit) {
            if (id == null) throw new Error('Missing row id for edit.');
            await contributionService.updateRow(type, id, result.value);
            await showSaveToast(`${toastName} updated.`);
        } else {
            await contributionService.saveRow(type, result.value);
            await showSaveToast(`${toastName} added.`);
        }
        onSaved?.();
    } catch (e) {
        const msg = e.data?.errors
            ? Object.values(e.data.errors).flat().join(', ')
            : e.message;
        Swal.fire({ icon: 'error', title: 'Save failed', text: msg, ...swalTheme() });
    }
}

/* ================================================================== */
/* 2) Delete confirmation helper                                      */
/* ================================================================== */
/**
 * Reusable delete confirmation dialog (dark-mode aware).
 *
 * @param {Object} opts
 * @param {string} opts.title        - dialog title (e.g. "Delete SSS Bracket?")
 * @param {string} [opts.html]       - custom HTML body (escaped by caller)
 * @param {string} [opts.text]       - plain text body (alternative to html)
 * @param {string} [opts.confirmText]- confirm button label (default: "Yes, delete it")
 * @param {string} [opts.cancelText] - cancel button label (default: "Cancel")
 * @returns {Promise<import('sweetalert2').SweetAlertResult>}
 */
export async function confirmDelete({
    title,
    html = null,
    text = null,
    confirmText = 'Yes, delete it',
    cancelText = 'Cancel',
}) {
    // 🆕 Permission guard
    if (!permissionManager.can('payroll-config.delete')) {
        await Swal.fire({
            icon: 'error',
            title: 'Access Denied',
            text: 'You do not have permission to delete payroll configuration.',
            confirmButtonColor: '#dc2626',
            ...swalTheme(),
        });
        return { isConfirmed: false };
    }

    return Swal.fire({
        icon: 'warning',
        title,
        ...(html ? { html } : { text }),
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        confirmButtonColor: '#dc2626',  // red-600
        cancelButtonColor: '#6b7280',   // gray-500
        reverseButtons: true,
        focusCancel: true,
        ...swalTheme(),
    });
}

/* ================================================================== */
/* 3) Lightweight top-right toast — for inline-edit saves             */
/* ================================================================== */
/**
 * Small top-right toast, dark-mode aware.
 *
 * @param {string} message
 */
export function showSaveToast(message = 'Configuration Saved') {
    const d = isDark();
    return Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: message,
        showConfirmButton: false,
        timer: 1800,
        timerProgressBar: true,
        background: d ? DARK.bg : LIGHT.bg,
        color: d ? DARK.fg : LIGHT.fg,
        didOpen: (el) => {
            el.addEventListener('mouseenter', Swal.stopTimer);
            el.addEventListener('mouseleave', Swal.resumeTimer);
        },
    });
}

/* ================================================================== */
/* 4) Helper: error dialog for inline forms                          */
/* ================================================================== */
/**
 * Show an error dialog for inline-edit forms that don't use preConfirm.
 * Extracts Laravel validation errors (e.data.errors) when present.
 *
 * @param {Error|any} e
 * @param {string}    [title]
 */
export function showSaveError(e, title = 'Save failed') {
    const msg = e?.data?.errors
        ? Object.values(e.data.errors).flat().join(', ')
        : (e?.message ?? 'Unknown error');
    return Swal.fire({ icon: 'error', title, text: msg, ...swalTheme() });
}

/* ================================================================== */
/* Internal helpers                                                   */
/* ================================================================== */

/**
 * Resolve a field's default value for rendering.
 * - If initialData has the key, use it (with type coercion)
 * - Otherwise fall back to f.default
 */
function resolveDefault(f, initialData) {
    if (initialData && Object.prototype.hasOwnProperty.call(initialData, f.key)) {
        const v = initialData[f.key];

        if (f.type === 'checkbox') {
            // Laravel boolean cast returns true/false, decimal casts return strings
            if (v === true || v === 1 || v === '1') return true;
            if (v === false || v === 0 || v === '0' || v == null) return false;
            return Boolean(v);
        }

        if (f.type === 'date') {
            if (!v) return '';
            // Accept "YYYY-MM-DD" or "YYYY-MM-DDTHH:mm:ss.000000Z"
            const s = String(v);
            const m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
            return m ? `${m[1]}-${m[2]}-${m[3]}` : '';
        }

        if (f.type === 'number') {
            if (v == null || v === '') return '';
            const n = Number(v);
            return Number.isFinite(n) ? String(n) : '';
        }

        // text / select / textarea
        return v == null ? '' : String(v);
    }

    // Fallback to static default
    if (f.type === 'checkbox') return !!f.default;
    return f.default ?? '';
}

function applyInputClasses() {
    document
        .querySelectorAll('.swal2-html-container input, .swal2-html-container select, .swal2-html-container textarea')
        .forEach(el => {
            el.classList.add(
                'w-full', 'rounded-md', 'border', 'px-2', 'py-1.5', 'text-sm',
                'border-gray-300', 'dark:border-gray-600',
                'bg-white', 'dark:bg-gray-700',
                'text-gray-800', 'dark:text-gray-100',
                'placeholder-gray-400', 'dark:placeholder-gray-500',
                'focus:outline-none', 'focus:ring-2', 'focus:ring-green-500',
                'transition-colors'
            );
            if (el.type === 'checkbox') {
                el.classList.add('accent-green-600', 'dark:accent-green-500');
            }
        });
}

function renderInput(f) {
    const id = `ab_${f.key}`;
    const base = [
        'w-full', 'rounded-md', 'border', 'px-2', 'py-1.5', 'text-sm',
        'border-gray-300', 'dark:border-gray-600',
        'bg-white', 'dark:bg-gray-700',
        'text-gray-800', 'dark:text-gray-100',
        'placeholder-gray-400', 'dark:placeholder-gray-500',
        'focus:outline-none', 'focus:ring-2', 'focus:ring-green-500',
        'transition-colors',
    ].join(' ');

    if (f.type === 'checkbox') {
        return `<input type="checkbox" id="${id}"
                    class="h-4 w-4 rounded border-gray-300 dark:border-gray-600
                           bg-white dark:bg-gray-700 accent-green-600 dark:accent-green-500"
                    ${f.default ? 'checked' : ''}>`;
    }

    if (f.type === 'date') {
        return `<input type="date" id="${id}" class="${base}" value="${escapeAttr(f.default ?? '')}">`;
    }

    if (f.type === 'number') {
        return `<input type="number" id="${id}" class="${base}"
                    step="${f.step ?? '0.01'}"
                    ${f.min != null ? `min="${f.min}"` : ''}
                    ${f.max != null ? `max="${f.max}"` : ''}
                    value="${escapeAttr(f.default ?? '')}">`;
    }

    if (f.type === 'select') {
        const options = (f.options ?? [])
            .map(o => {
                const val   = typeof o === 'string' ? o : o.value;
                const label = typeof o === 'string' ? o : o.label;
                const sel   = String(f.default) === String(val) ? 'selected' : '';
                return `<option value="${escapeAttr(val)}" ${sel}>${escapeHtml(label)}</option>`;
            })
            .join('');
        return `<select id="${id}" class="${base}">${options}</select>`;
    }

    return `<input type="text" id="${id}" class="${base}" value="${escapeAttr(f.default ?? '')}">`;
}

function escapeAttr(s) {
    return String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
}