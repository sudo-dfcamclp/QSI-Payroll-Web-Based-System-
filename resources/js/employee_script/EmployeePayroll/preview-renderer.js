// preview-renderer.js
const PREVIEW_ACTIVE = ['border-green-200', 'bg-green-50', 'text-green-700', 'dark:border-green-900', 'dark:bg-green-900/20', 'dark:text-green-400'];
const PREVIEW_MUTED = ['border-gray-200', 'bg-gray-50', 'text-gray-400', 'dark:border-gray-700', 'dark:bg-gray-900/40', 'dark:text-gray-500'];

export function createPreviewRenderer({ panel, view, get }) {
    function formatMoneySafe(value) {
        const num = Number(value) || 0;
        const ABSOLUTE_MAX = 999_999_999.99;
        if (Math.abs(num) > ABSOLUTE_MAX) {
            return num < 0 ? '−₱999,999,999.99+' : '₱999,999,999.99+';
        }
        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(num);
    }

    function setPreviewText(el, value) {
        if (!el) return;
        const formatted = formatMoneySafe(value);
        el.textContent = formatted;
        el.title = formatted;

        const len = formatted.length;
        el.classList.remove('text-xs', 'text-[11px]', 'text-[10px]', 'text-[9px]');
        if (len <= 12) el.classList.add('text-xs');
        else if (len <= 15) el.classList.add('text-[11px]');
        else if (len <= 18) el.classList.add('text-[10px]');
        else el.classList.add('text-[9px]');

        if (el.classList.contains('payroll-preview')) {
            const isZero = (Number(value) || 0) === 0;
            el.classList.remove(...PREVIEW_ACTIVE, ...PREVIEW_MUTED);
            el.classList.add(...(isZero ? PREVIEW_MUTED : PREVIEW_ACTIVE));
        }
    }

    function renderPreviews(result) {
        const earnings = result?.earnings || {};
        const deductions = result?.deductions || {};

        panel.querySelectorAll('[data-preview-key]').forEach(el => {
            const key = el.dataset.previewKey;
            if (earnings[key] !== undefined) {
                setPreviewText(el, earnings[key]);
            }
        });

        const deductionMap = {
            absent_ded: 'previewDaysAbsent',
            tardy_ded: 'previewLateHours',
            sss_ee: 'previewSSS',
            pagibig_ee: 'previewPagibig',
            philhealth_ee: 'previewPhilhealth',
            wtax: 'previewWithholdingTax',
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

    return {
        formatMoneySafe,
        setPreviewText,
        renderPreviews,
        resetPreviews,
    };
}