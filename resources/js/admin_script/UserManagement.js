import Swal from 'sweetalert2';
import { initUserManagementDelete } from './UserManagementDelete';

export async function init(panel) {
    const userGrid = panel.querySelector('#userGrid');
    const emptyState = panel.querySelector('#emptyState');
    const userSearch = panel.querySelector('#userSearch');
    const statusFilter = panel.querySelector('#statusFilter');
    const pagination = panel.querySelector('#pagination');
    const activeUserTab = panel.querySelector('#activeUserTab');
    const deletedUserTab = panel.querySelector('#deletedUserTab');
    const activeUsersContent = panel.querySelector('#activeUsersContent');
    const deletedUsersContent = panel.querySelector('#deletedUsersContent');

    if (!userGrid) return;

    const APP_URL = document
        .querySelector('meta[name="app-url"]')
        ?.getAttribute('content')
        ?.replace(/\/$/, '') || '';

    const usersUrl = userGrid.dataset.usersUrl;
    const statusBaseUrl = userGrid.dataset.statusUrl;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const userTypesUrl = userGrid.dataset.userTypesUrl || '/api/admin/user-types';
    const userTypeBaseUrl = userGrid.dataset.userTypeUrl || '/api/admin/users';

    let users = [];
    let currentPage = 1;
    let searchTimer = null;
    let cachedUserTypes = null;

    const deleteManager = initUserManagementDelete(panel);

    function isDarkMode() {
        return document.documentElement.classList.contains('dark');
    }

    function getSwalTheme() {
        return isDarkMode()
            ? { background: '#374151', color: '#f3f4f6', confirmButtonColor: '#16a34a', cancelButtonColor: '#4b5563' }
            : { background: '#ffffff', color: '#1f2937', confirmButtonColor: '#16a34a', cancelButtonColor: '#6b7280' };
    }

    function showToast(message, icon = 'success') {
        const theme = getSwalTheme();
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon,
            title: message,
            showConfirmButton: false,
            timer: 2500,
            timerProgressBar: true,
            background: theme.background,
            color: theme.color
        });
    }

    async function fetchUserTypes() {
        if (cachedUserTypes) return cachedUserTypes;
        try {
            const response = await fetch(userTypesUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await parseJsonResponse(response);
            if (!response.ok || !data.success) throw new Error(getErrorMessage(data, 'Unable to load user types.'));

            cachedUserTypes = Array.isArray(data.data) ? data.data : [];
            return cachedUserTypes;
        } catch (error) {
            showToast(error.message || 'Unable to load user types.', 'error');
            return [];
        }
    }

    async function handleSetUserType(userId) {
        const user = users.find(item => Number(item.user_id) === Number(userId));
        if (!user) return;

        const types = await fetchUserTypes();
        if (!types.length) {
            showToast('No user types available.', 'error');
            return;
        }

        // ✅ I-check kung may user_type. Kung wala, default sa 0 (Not Assigned)
        const currentTypeId = (user.user_type !== null && user.user_type !== undefined && user.user_type !== '') 
            ? Number(user.user_type) 
            : 0;

        const theme = getSwalTheme();

        const listHtml = types.map(t => {
            const typeId = Number(t.id); // Ensure number
            const checked = typeId === currentTypeId ? 'checked' : '';
            const highlight = checked ? 'bg-green-50 dark:bg-green-900/30' : '';
            
            // ✅ Disable checkbox kung HINDI siya ang naka-check at may naka-check na
            const disabled = (currentTypeId !== 0 && typeId !== currentTypeId) ? 'disabled' : '';
            const opacity = (currentTypeId !== 0 && typeId !== currentTypeId) ? 'opacity-50' : '';

            return `
                <label class="ut-row flex items-center gap-3 px-3 py-2.5 rounded-lg
                              cursor-pointer transition-colors
                              hover:bg-gray-100 dark:hover:bg-gray-600
                              text-gray-800 dark:text-gray-100 ${highlight} ${opacity}">
                    <input type="checkbox"
                           class="ut-checkbox w-4 h-4 rounded border-gray-300 dark:border-gray-500
                                  accent-green-600 dark:accent-green-500 cursor-pointer"
                           data-type-id="${typeId}"
                           ${checked} ${disabled}>
                    <span class="text-sm font-medium">${escapeHtml(t.name)}</span>
                </label>
            `;
        }).join('');

        const result = await Swal.fire({
            title: 'Set User Type',
            html: `
                <div class="text-left">
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
                        Select one user type for <strong>${escapeHtml(user.username || '')}</strong>.
                        Only one can be assigned.
                    </p>
                    <div id="utList" class="flex flex-col gap-1 max-h-64 overflow-y-auto pr-1">
                        ${listHtml}
                    </div>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mt-3">
                        Tip: Uncheck to clear the assigned type.
                    </p>
                </div>
            `,
            background: theme.background,
            color: theme.color,
            showCancelButton: true,
            confirmButtonColor: theme.confirmButtonColor,
            cancelButtonColor: theme.cancelButtonColor,
            confirmButtonText: 'Save',
            cancelButtonText: 'Cancel',
            focusConfirm: false,
            didOpen: () => {
                const list = document.getElementById('utList');
                if (!list) return;

                list.addEventListener('change', (event) => {
                    const target = event.target;
                    if (!target.classList.contains('ut-checkbox')) return;
                    const allCheckboxes = list.querySelectorAll('.ut-checkbox');

                    if (target.checked) {
                        allCheckboxes.forEach(cb => {
                            if (cb !== target) {
                                cb.checked = false;
                                cb.closest('.ut-row')?.classList.remove('bg-green-50', 'dark:bg-green-900/30');
                                cb.disabled = true;
                                cb.closest('.ut-row')?.classList.add('opacity-50');
                            }
                        });
                        target.closest('.ut-row')?.classList.add('bg-green-50', 'dark:bg-green-900/30');
                    } else {
                        allCheckboxes.forEach(cb => {
                            cb.disabled = false;
                            cb.closest('.ut-row')?.classList.remove('opacity-50');
                            cb.closest('.ut-row')?.classList.remove('bg-green-50', 'dark:bg-green-900/30');
                        });
                    }
                });
            },
            preConfirm: () => {
                const list = document.getElementById('utList');
                const checked = list?.querySelector('.ut-checkbox:checked');
                const selectedId = checked ? Number(checked.dataset.typeId) : 0; // ✅ Default to 0 (Not Assigned) kung walang check

                return { user_type: selectedId };
            }
        });

        if (!result.isConfirmed || !result.value) return;
        await updateUserType(userId, result.value.user_type);
    }

    async function updateUserType(userId, userTypeId) {
        try {
            const response = await fetch(`${userTypeBaseUrl}/${encodeURIComponent(userId)}/user-type`, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ user_type: userTypeId })
            });

            const data = await parseJsonResponse(response);
            if (!response.ok || !data.success) throw new Error(getErrorMessage(data, 'Unable to update user type.'));

            const idx = users.findIndex(u => Number(u.user_id) === Number(userId));
            if (idx !== -1 && data.user) {
                users[idx] = {
                    ...users[idx],
                    user_type:      data.user.user_type, // ✅ Int o Null galing controller
                    user_type_name: data.user.user_type_name,
                };
            }

            renderUsers();
            showToast(data.message || 'User type updated successfully.', 'success');
        } catch (error) {
            showToast(error.message || 'Unable to update user type.', 'error');
        }
    }

    async function loadUsers(page = 1) {
        currentPage = page;
        showLoading();
        try {
            const params = new URLSearchParams({
                page: String(page),
                search: userSearch?.value.trim() || '',
                status: statusFilter?.value || 'all'
            });

            const response = await fetch(`${usersUrl}?${params.toString()}`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });

            const data = await parseJsonResponse(response);
            if (!response.ok || !data.success) throw new Error(getErrorMessage(data, 'Unable to load users.'));

            users = Array.isArray(data.users) ? data.users : [];
            renderUsers();
            renderPagination(data.pagination);

            if (users.length === 0) showEmpty(); else showUsers();
        } catch (error) {
            showError(error.message);
        }
    }

    function renderUsers() {
        if (!userGrid) return;
        userGrid.innerHTML = users.map(createUserCard).join('');
    }

    function createUserCard(user) {
        const userId = user.user_id;
        const username = escapeHtml(user.username || '');
        const email = escapeHtml(user.email || '');
        const status = String(user.status || 'pending').toLowerCase();
        const initials = getInitials(user.username || user.email || 'U');

        const profile = String(user.profile || '').trim();
        let profileDisplay = '';

        if (profile) {
            const profileUrl = `${APP_URL}/${profile.replace(/^\/+/, '')}`;
            profileDisplay = `
                <img src="${escapeHtml(profileUrl)}" alt="${username}" class="w-11 h-11 rounded-xl object-cover shrink-0" loading="lazy" onerror="this.onerror=null; this.style.display='none'; this.nextElementSibling.classList.remove('hidden'); this.nextElementSibling.classList.add('flex');">
                <div class="hidden w-11 h-11 rounded-xl bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 items-center justify-center font-semibold shrink-0">${initials}</div>
            `;
        } else {
            profileDisplay = `<div class="w-11 h-11 rounded-xl bg-green-50 dark:bg-green-900/30 text-green-600 dark:text-green-400 flex items-center justify-center font-semibold shrink-0">${initials}</div>`;
        }

        let statusClass = 'bg-yellow-50 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-300';
        let statusIcon = 'fa-clock';
        if (status === 'active') { statusClass = 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-300'; statusIcon = 'fa-circle-check'; }
        if (status === 'disabled') { statusClass = 'bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300'; statusIcon = 'fa-circle-xmark'; }

        // ✅ Display badge logic
        let typeBadge = '';
        if (user.user_type != null && user.user_type > 0) {
            typeBadge = `
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300">
                    <i class="fa-solid fa-user-tag"></i>
                    ${escapeHtml(user.user_type_name || `Type #${user.user_type}`)}
                </span>
            `;
        }

        return `
            <div class="relative bg-white dark:bg-gray-700 rounded-2xl border border-gray-100 dark:border-gray-600 shadow-sm p-5" data-user-card data-user-id="${escapeHtml(String(userId))}" data-username="${username}">
                <div class="flex items-start justify-between">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="shrink-0">${profileDisplay}</div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate">${username}</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-300 truncate mt-1">${email}</p>
                        </div>
                    </div>
                    <div class="relative">
                        <button type="button" class="user-menu-button w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer" data-user-menu-button>
                            <i class="fa-solid fa-ellipsis-vertical"></i>
                        </button>
                        <div class="user-menu hidden absolute right-0 top-9 z-20 w-52 bg-white dark:bg-gray-700 rounded-xl border border-gray-100 dark:border-gray-600 shadow-lg overflow-hidden">
                            <button type="button" class="w-full flex items-center gap-3 px-4 py-3 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer" data-user-action="status" data-user-id="${escapeHtml(String(userId))}">
                                <i class="fa-solid ${status === 'active' ? 'fa-user-slash' : 'fa-user-check'} w-4"></i>
                                <span>${status === 'active' ? 'Disable User' : 'Activate User'}</span>
                            </button>
                            <button type="button" class="w-full flex items-center gap-3 px-4 py-3 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer" data-user-action="user-type" data-user-id="${escapeHtml(String(userId))}">
                                <i class="fa-solid fa-user-tag w-4"></i>
                                <span>Set User Type</span>
                            </button>
                            <button type="button" class="w-full flex items-center gap-3 px-4 py-3 text-sm text-gray-700 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer" data-user-action="reset-password" data-user-id="${escapeHtml(String(userId))}">
                                <i class="fa-solid fa-key w-4"></i>
                                <span>Reset Password</span>
                            </button>
                            <button type="button" class="user-delete-action w-full flex items-center gap-3 px-4 py-3 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/30 transition cursor-pointer" data-user-action="delete" data-user-id="${escapeHtml(String(userId))}">
                                <i class="fa-solid fa-trash w-4"></i>
                                <span>Delete User</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-medium ${statusClass}">
                        <i class="fa-solid ${statusIcon}"></i>
                        ${escapeHtml(status.charAt(0).toUpperCase() + status.slice(1))}
                    </span>
                    ${typeBadge}
                </div>
            </div>
        `;
    }

    // --- Existing Helper Functions (Hindi binago) ---
    function renderPagination(data) {
        if (!pagination) return;
        if (!data || data.last_page <= 1) { pagination.innerHTML = ''; return; }
        pagination.innerHTML = `
            <div class="flex items-center justify-between mt-6">
                <p class="text-sm text-gray-500 dark:text-gray-300">Showing ${escapeHtml(String(data.from || 0))} to ${escapeHtml(String(data.to || 0))} of ${escapeHtml(String(data.total || 0))} users</p>
                <div class="flex items-center gap-2">${createPageButtons(data)}</div>
            </div>`;
    }

    function createPageButtons(data) {
        const buttons = [];
        const current = Number(data.current_page);
        const last = Number(data.last_page);
        if (current > 1) buttons.push(`<button type="button" data-page="${current - 1}" class="user-page-button w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 dark:border-gray-500 text-gray-600 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer"><i class="fa-solid fa-chevron-left text-xs"></i></button>`);
        for (let page = 1; page <= last; page++) {
            if (page === 1 || page === last || Math.abs(page - current) <= 1) {
                buttons.push(`<button type="button" data-page="${page}" class="user-page-button w-9 h-9 flex items-center justify-center rounded-lg border ${page === current ? 'border-green-500 bg-green-500 text-white' : 'border-gray-200 dark:border-gray-500 text-gray-600 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600'} text-sm transition cursor-pointer">${page}</button>`);
            } else if ((page === current - 2 && current > 3) || (page === current + 2 && current < last - 2)) {
                buttons.push(`<span class="w-9 h-9 flex items-center justify-center text-gray-400 dark:text-gray-400">...</span>`);
            }
        }
        if (current < last) buttons.push(`<button type="button" data-page="${current + 1}" class="user-page-button w-9 h-9 flex items-center justify-center rounded-lg border border-gray-200 dark:border-gray-500 text-gray-600 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-600 transition cursor-pointer"><i class="fa-solid fa-chevron-right text-xs"></i></button>`);
        return buttons.join('');
    }

    function showLoading() { userGrid.classList.add('opacity-50', 'pointer-events-none'); if (emptyState) { emptyState.classList.add('hidden'); emptyState.classList.remove('flex'); } }
    function showUsers() { userGrid.classList.remove('hidden', 'opacity-50', 'pointer-events-none'); if (emptyState) { emptyState.classList.add('hidden'); emptyState.classList.remove('flex'); } }
    function showEmpty() { userGrid.classList.add('hidden'); userGrid.classList.remove('opacity-50', 'pointer-events-none'); if (pagination) pagination.innerHTML = ''; if (emptyState) { emptyState.classList.remove('hidden'); emptyState.classList.add('flex'); } }
    function showError(message) { userGrid.innerHTML = ''; userGrid.classList.remove('opacity-50', 'pointer-events-none'); userGrid.classList.add('hidden'); if (pagination) pagination.innerHTML = ''; if (emptyState) { emptyState.classList.remove('hidden'); emptyState.classList.add('flex'); const title = emptyState.querySelector('h3'); const text = emptyState.querySelector('p'); if (title) title.textContent = 'Unable to load users'; if (text) text.textContent = message || 'Something went wrong while loading the users.'; } }
    function closeMenus() { panel.querySelectorAll('.user-menu').forEach(menu => menu.classList.add('hidden')); }
    
    async function handleStatusAction(userId) {
        const user = users.find(item => Number(item.user_id) === Number(userId));
        if (!user) return;
        const nextStatus = user.status === 'active' ? 'disabled' : 'active';
        const actionText = nextStatus === 'active' ? 'activate' : 'disable';
        const theme = getSwalTheme();
        const result = await Swal.fire({ title: `${nextStatus === 'active' ? 'Activate' : 'Disable'} User?`, text: `Are you sure you want to ${actionText} ${user.username}?`, icon: 'question', background: theme.background, color: theme.color, showCancelButton: true, confirmButtonColor: theme.confirmButtonColor, cancelButtonColor: theme.cancelButtonColor, confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Disable', cancelButtonText: 'Cancel' });
        if (!result.isConfirmed) return;
        await updateUserStatus(userId);
    }

    async function updateUserStatus(userId) {
        try {
            const response = await fetch(`${statusBaseUrl}/${encodeURIComponent(userId)}/status`, { method: 'PATCH', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await parseJsonResponse(response);
            if (!response.ok || !data.success) throw new Error(getErrorMessage(data, 'Unable to update user status.'));
            await loadUsers(currentPage);
            showToast(data.message || 'User status updated successfully.', 'success');
        } catch (error) { showToast(error.message || 'Unable to update user status.', 'error'); }
    }

    async function handleResetPassword(userId) {
        const user = users.find(item => Number(item.user_id) === Number(userId));
        if (!user) return;
        let password = ''; let confirmedPassword = ''; const theme = getSwalTheme();
        const result = await Swal.fire({ title: 'Reset Password', html: `<input id="resetPassword" type="password" class="swal2-input" placeholder="New password"><input id="resetPasswordConfirm" type="password" class="swal2-input" placeholder="Confirm password">`, background: theme.background, color: theme.color, showCancelButton: true, confirmButtonColor: theme.confirmButtonColor, cancelButtonColor: theme.cancelButtonColor, confirmButtonText: 'Reset Password', cancelButtonText: 'Cancel', preConfirm: () => { password = document.querySelector('#resetPassword')?.value || ''; confirmedPassword = document.querySelector('#resetPasswordConfirm')?.value || ''; if (password.length < 8) { Swal.showValidationMessage('Password must be at least 8 characters.'); return false; } if (password !== confirmedPassword) { Swal.showValidationMessage('Passwords do not match.'); return false; } return true; } });
        if (!result.isConfirmed) return;
        await resetUserPassword(userId, password, confirmedPassword);
    }

    async function resetUserPassword(userId, password, confirmedPassword) {
        try {
            const response = await fetch(`${statusBaseUrl}/${encodeURIComponent(userId)}/password`, { method: 'PATCH', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ password, password_confirmation: confirmedPassword }) });
            const data = await parseJsonResponse(response);
            if (!response.ok || !data.success) throw new Error(getErrorMessage(data, 'Unable to reset user password.'));
            showToast(data.message || 'User password reset successfully.', 'success');
        } catch (error) { showToast(error.message || 'Unable to reset user password.', 'error'); }
    }

    function initTabs() {
        if (activeUserTab) {
            activeUserTab.addEventListener('click', async () => {
                activeUserTab.classList.add('text-green-600', 'dark:text-green-400', 'font-semibold'); activeUserTab.classList.remove('text-gray-500', 'dark:text-gray-300', 'font-medium');
                deletedUserTab?.classList.remove('text-green-600', 'dark:text-green-400', 'font-semibold'); deletedUserTab?.classList.add('text-gray-500', 'dark:text-gray-300', 'font-medium');
                activeUserTab.querySelector('span')?.classList.remove('hidden'); deletedUserTab?.querySelector('span')?.classList.add('hidden');
                activeUsersContent?.classList.remove('hidden'); deletedUsersContent?.classList.add('hidden');
                await loadUsers(currentPage);
            });
        }
        if (deletedUserTab) {
            deletedUserTab.addEventListener('click', async () => {
                deletedUserTab.classList.add('text-green-600', 'dark:text-green-400', 'font-semibold'); deletedUserTab.classList.remove('text-gray-500', 'dark:text-gray-300', 'font-medium');
                activeUserTab?.classList.remove('text-green-600', 'dark:text-green-400', 'font-semibold'); activeUserTab?.classList.add('text-gray-500', 'dark:text-gray-300', 'font-medium');
                deletedUserTab.querySelector('span')?.classList.remove('hidden'); activeUserTab?.querySelector('span')?.classList.add('hidden');
                deletedUsersContent?.classList.remove('hidden'); activeUsersContent?.classList.add('hidden');
                await deleteManager.loadDeletedUsers(1);
            });
        }
    }

    function handleSearch() { clearTimeout(searchTimer); searchTimer = setTimeout(() => { loadUsers(1); }, 300); }
    function handlePagination(event) { const button = event.target.closest('.user-page-button'); if (!button) return; const page = Number(button.dataset.page); if (!page || page === currentPage) return; loadUsers(page); }
    
    function handleActions(event) {
        const menuButton = event.target.closest('[data-user-menu-button]');
        if (menuButton) { event.stopPropagation(); const menu = menuButton.parentElement?.querySelector('.user-menu'); if (!menu) return; const isHidden = menu.classList.contains('hidden'); closeMenus(); if (isHidden) menu.classList.remove('hidden'); return; }
        const action = event.target.closest('[data-user-action]');
        if (!action) return;
        const userId = action.dataset.userId; const userAction = action.dataset.userAction;
        closeMenus();
        if (userAction === 'status') handleStatusAction(userId);
        if (userAction === 'user-type') handleSetUserType(userId);
        if (userAction === 'reset-password') handleResetPassword(userId);
    }

    function handleDeleteRefresh() { loadUsers(currentPage); }
    function escapeHtml(value) { return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); }
    function getInitials(value) { const words = String(value).trim().split(/\s+/).filter(Boolean); if (words.length === 0) return 'U'; if (words.length === 1) return words[0].substring(0, 2).toUpperCase(); return `${words[0][0]}${words[words.length - 1][0]}`.toUpperCase(); }

    async function parseJsonResponse(response) {
        const text = await response.text();
        try { return text ? JSON.parse(text) : {}; } 
        catch { throw new Error(response.status === 419 ? 'Your session has expired. Please refresh the page.' : 'The server returned an invalid response.'); }
    }

    function getErrorMessage(data, fallback) {
        if (data?.message) return data.message;
        if (data?.errors) { const firstError = Object.values(data.errors).flat()[0]; if (firstError) return firstError; }
        return fallback;
    }

    function initEvents() {
        userSearch?.addEventListener('input', handleSearch);
        statusFilter?.addEventListener('change', () => loadUsers(1));
        pagination?.addEventListener('click', handlePagination);
        userGrid.addEventListener('click', handleActions);
        panel.addEventListener('click', event => { if (!event.target.closest('[data-user-menu-button]') && !event.target.closest('.user-menu')) closeMenus(); });
        panel.addEventListener('user-management:active-deleted', handleDeleteRefresh);
    }

    initTabs(); initEvents(); await loadUsers(1);
}