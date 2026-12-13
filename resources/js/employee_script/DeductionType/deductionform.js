import Swal from 'sweetalert2';
import { API } from './config.js';
import permissionManager from '../../components/permission-manager.js';

// Dark mode helper
function isDark() {
    return document.documentElement.classList.contains('dark');
}

export function createDeductionTypeForm({ panel, get }) {
    const listContainer = get('deductionTypeList');
    const addButton = get('btnAddDeductionType');

    // Fetch and Render the List
    async function loadList() {
        if (!listContainer) return;
        
        listContainer.innerHTML = `
            <div class="text-center py-8 text-gray-500 dark:text-gray-400">
                <i class="fa-solid fa-spinner fa-spin mb-2"></i>
                <p>Loading deduction types...</p>
            </div>
        `;

        try {
            const res = await fetch(API.index, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await res.json();

            if (!data.success) throw new Error('Failed to load data.');

            if (data.data.length === 0) {
                listContainer.innerHTML = `
                    <div class="text-center py-8 text-gray-500 dark:text-gray-400">
                        <p>No deduction types found.</p>
                    </div>
                `;
                return;
            }

            // Render list with Trashcan Icon
            listContainer.innerHTML = data.data.map(item => `
                <div class="flex items-center justify-between bg-gray-50 dark:bg-gray-800 rounded-xl px-4 py-3 border border-gray-100 dark:border-gray-700 hover:shadow-sm transition">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="text-xs font-mono text-gray-400 dark:text-gray-500 w-8 shrink-0">${item.id}</span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate">${escapeHtml(item.title)}</p>
                            ${item.description ? `<p class="text-xs text-gray-500 dark:text-gray-400 truncate mt-0.5">${escapeHtml(item.description)}</p>` : ''}
                        </div>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        ${item.status ? '<span class="px-2.5 py-1 rounded-md text-xs font-medium bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">Active</span>' : '<span class="px-2.5 py-1 rounded-md text-xs font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">Inactive</span>'}
                        
                        <!-- 🆕 Trashcan Icon -->
                        <button type="button" 
                            class="btn-delete-type text-gray-400 hover:text-red-600 dark:hover:text-red-400 transition-colors p-1 cursor-pointer" 
                            data-id="${item.id}" 
                            data-title="${escapeHtml(item.title)}"
                            title="Delete Deduction Type">
                            <i class="fa-solid fa-trash-can pointer-events-none"></i>
                        </button>
                    </div>
                </div>
            `).join('');

            // Attach event listeners to the trashcan buttons
            listContainer.querySelectorAll('.btn-delete-type').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const id = e.currentTarget.dataset.id;
                    const title = e.currentTarget.dataset.title;
                    deleteType(id, title);
                });
            });

        } catch (error) {
            console.error(error);
            listContainer.innerHTML = `
                <div class="text-center py-8 text-red-500 dark:text-red-400">
                    <p>Failed to load deduction types.</p>
                </div>
            `;
        }
    }

    // 🆕 Delete Function
    async function deleteType(id, title) {
        if (!permissionManager.can('deduction-type.delete')) {
            Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to delete deduction types.',
                confirmButtonColor: '#dc2626',
                background: isDark() ? '#374151' : '#ffffff',
                color: isDark() ? '#f3f4f6' : '#1f2937',
            });
            return;
        }

        const dark = isDark();

        const result = await Swal.fire({
            icon: 'warning',
            title: 'Delete Deduction Type?',
            html: `Are you sure you want to delete <strong>${escapeHtml(title)}</strong>?<br><span class="text-sm text-red-500">This action cannot be undone.</span>`,
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            background: dark ? '#1f2937' : '#ffffff',
            color: dark ? '#f3f4f6' : '#1f2937',
        });

        if (!result.isConfirmed) return;

        try {
            const res = await fetch(`${API.index}/${id}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                credentials: 'same-origin'
            });
            
            const data = await res.json();
            
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Failed to delete.');
            }

            Swal.fire({
                icon: 'success',
                title: 'Deleted!',
                text: 'Deduction type deleted successfully.',
                timer: 1500,
                showConfirmButton: false,
                background: dark ? '#1f2937' : '#ffffff',
                color: dark ? '#f3f4f6' : '#1f2937',
            });
            
            loadList(); // Refresh list
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message,
                confirmButtonColor: '#dc2626',
                background: dark ? '#1f2937' : '#ffffff',
                color: dark ? '#f3f4f6' : '#1f2937',
            });
        }
    }

    // Open Add Modal
    async function openAddModal() {
        if (!permissionManager.can('deduction-type.create')) {
            Swal.fire({
                icon: 'error',
                title: 'Access Denied',
                text: 'You do not have permission to add deduction types.',
                confirmButtonColor: '#dc2626',
                background: isDark() ? '#374151' : '#ffffff',
                color: isDark() ? '#f3f4f6' : '#1f2937',
            });
            return;
        }

        const dark = isDark();

        const result = await Swal.fire({
            title: 'Add Deduction Type',
            html: `
                <div class="text-left space-y-4 mt-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Title <span class="text-red-500">*</span></label>
                        <input id="swalDTTitle" type="text" placeholder="e.g. Salary Loan" class="w-full h-11 px-3 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description (Optional)</label>
                        <textarea id="swalDTDesc" placeholder="Brief description..." class="w-full h-24 px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500 resize-none"></textarea>
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Save',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            background: dark ? '#1f2937' : '#ffffff',
            color: dark ? '#f3f4f6' : '#1f2937',
            focusConfirm: false,
            preConfirm: async () => {
                const title = document.getElementById('swalDTTitle').value.trim();
                const desc = document.getElementById('swalDTDesc').value.trim();

                if (!title) {
                    Swal.showValidationMessage('Title is required.');
                    return false;
                }

                try {
                    const res = await fetch(API.store, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ title, description: desc })
                    });
                    
                    const data = await res.json();
                    
                    if (!res.ok || !data.success) {
                        if (data.errors && data.errors.title) {
                            throw new Error(data.errors.title[0]);
                        }
                        throw new Error(data.message || 'Failed to save.');
                    }
                    
                    return true;
                } catch (error) {
                    Swal.showValidationMessage(error.message);
                    return false;
                }
            }
        });

        if (result.isConfirmed) {
            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text: 'Deduction type added.',
                timer: 1500,
                showConfirmButton: false,
                background: dark ? '#1f2937' : '#ffffff',
                color: dark ? '#f3f4f6' : '#1f2937',
            });
            loadList(); // Refresh list
        }
    }

    return {
        render: () => loadList(),
        mount: () => {
            if (addButton) {
                addButton.addEventListener('click', openAddModal);
            }
            loadList();
        }
    };
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
}