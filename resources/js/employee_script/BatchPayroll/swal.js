import Swal from 'sweetalert2';

const theme = () => {
    const dark = document.documentElement.classList.contains('dark');
    return { background: dark ? '#1f2937' : '#ffffff', color: dark ? '#e5e7eb' : '#111827' };
};

export function loading(text) {
    if (Swal.isVisible() && Swal.isLoading()) {
        Swal.getTitle().textContent = text;
        return;
    }
    Swal.fire({
        title: text,
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: () => Swal.showLoading(),
        ...theme(),
    });
}

export const close = () => Swal.close();

export const result = (icon, title, text = '') =>
    Swal.fire({ icon, title, text, confirmButtonColor: '#16a34a', ...theme() });

export const toast = (title, icon = 'info') =>
    Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 3000, showConfirmButton: false, ...theme() });

export async function confirmSave(count) {
    const answer = await Swal.fire({
        icon: 'question',
        title: `Save ${count} payroll?`,
        text: 'Mamarkahan silang Done.',
        showCancelButton: true,
        confirmButtonText: 'Save Payroll',
        confirmButtonColor: '#16a34a',
        cancelButtonColor: '#6b7280',
        ...theme(),
    });
    return answer.isConfirmed;
}