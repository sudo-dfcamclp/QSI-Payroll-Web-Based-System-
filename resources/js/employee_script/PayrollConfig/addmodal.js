// addmodal.js
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import { contributionService } from './contributionservice.js';

const DARK  = { bg: '#1f2937', fg: '#f3f4f6' }; // gray-800 / gray-100
const LIGHT = { bg: '#ffffff', fg: '#1f2937' }; // white / gray-800

function isDark() {
    return document.documentElement.classList.contains('dark');
}

function swalTheme() {
    const d = isDark();
    return {
        background: d ? DARK.bg : LIGHT.bg,
        color: d ? DARK.fg : LIGHT.fg,
        customClass: {
            popup: 'dark:bg-gray-800 dark:text-gray-100 rounded-xl',
            title: 'text-base font-semibold text-gray-800 dark:text-gray-100',
            htmlContainer: 'text-sm',
        },
    };
}

/* ================================================================== */
/* 1) Bracket modal — SSS / Pag-IBIG                                  */
/* ================================================================== */
/**
 * @param {Object}   opts
 * @param {string}   opts.type      - 'sss' | 'pagibig' | 'philhealth'
 * @param {Array}    opts.fields    - [{ key, label, type, required, step, min, max, default, options }]
 * @param {Function} [opts.validate]- (payload) => string[]
 * @param {Function} [opts.onSaved] - callback after successful save
 */
export async function openAddBracketModal({ type, fields, validate, onSaved }) {
    const html = `
        <div class="grid grid-cols-2 gap-3 text-left max-h-[60vh] overflow-y-auto pr-1
                    scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100
                    dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800">
            ${fields.map(f => `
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
        title: `Add ${type.toUpperCase()} Bracket`,
        html,
        width: 720,
        showCancelButton: true,
        confirmButtonText: 'Save Bracket',
        confirmButtonColor: '#16a34a',
        cancelButtonColor: '#6b7280',
        focusConfirm: false,
        didOpen: applyInputClasses,
        preConfirm: () => {
            const payload = {};
            const errors = [];

            for (const f of fields) {
                const el = document.getElementById(`ab_${f.key}`);
                if (!el) continue;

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
                    if (Number.isNaN(num)) errors.push(`${f.label} must be a number.`);
                    else if (f.min != null && num < f.min) errors.push(`${f.label} must be ≥ ${f.min}.`);
                    else if (f.max != null && num > f.max) errors.push(`${f.label} must be ≤ ${f.max}.`);
                    else payload[f.key] = num;
                } else {
                    payload[f.key] = raw;
                }
            }

            if (validate) errors.push(...validate(payload));

            if (errors.length) {
                Swal.showValidationMessage(errors.join('<br>'));
                return false;
            }
            return payload;
        },
        ...swalTheme(),
    });

    if (!result.isConfirmed || !result.value) return;

    try {
        await contributionService.saveRow(type, result.value);
        await showSaveToast(`${type.toUpperCase()} bracket added.`);
        onSaved?.();
    } catch (e) {
        const msg = e.data?.errors
            ? Object.values(e.data.errors).flat().join(', ')
            : e.message;
        Swal.fire({ icon: 'error', title: 'Save failed', text: msg, ...swalTheme() });
    }
}

/* ================================================================== */
/* 2) Lightweight top-right toast — for inline-edit saves             */
/* ================================================================== */
/**
 * Small top-right toast, dark-mode aware.
 * Used by inline-edit forms (e.g. PhilHealth Edit → Save flow).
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
/* 3) Helper: error dialog for inline forms                          */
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
    const common = `id="${id}" class="${base}"`;

    if (f.type === 'checkbox') {
        return `<input type="checkbox" id="${id}"
                    class="h-4 w-4 rounded border-gray-300 dark:border-gray-600
                           bg-white dark:bg-gray-700 accent-green-600 dark:accent-green-500"
                    ${f.default ? 'checked' : ''}>`;
    }
    if (f.type === 'date') {
        return `<input type="date" ${common} value="${f.default ?? ''}">`;
    }
    if (f.type === 'number') {
        return `<input type="number" ${common}
                    step="${f.step ?? '0.01'}"
                    ${f.min != null ? `min="${f.min}"` : ''}
                    ${f.max != null ? `max="${f.max}"` : ''}
                    value="${f.default ?? ''}">`;
    }
    if (f.type === 'select') {
        const options = (f.options ?? [])
            .map(o => {
                const val   = typeof o === 'string' ? o : o.value;
                const label = typeof o === 'string' ? o : o.label;
                const sel   = f.default === val ? 'selected' : '';
                return `<option value="${val}" ${sel}>${label}</option>`;
            })
            .join('');
        return `<select ${common}>${options}</select>`;
    }
    return `<input type="text" ${common} value="${f.default ?? ''}">`;
}