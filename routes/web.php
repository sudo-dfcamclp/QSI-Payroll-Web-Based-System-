<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ClientMasterController;
use App\Http\Controllers\DtrSummaryReportController;
use App\Http\Controllers\EmployeeDeductionController;
use App\Http\Controllers\EmployeeMasterController;
use App\Http\Controllers\EndContractController;
use App\Http\Controllers\EmployeeBatchController;
use App\Http\Controllers\ClientPayrollController;
use App\Http\Controllers\PayrollCutoffController;
use App\Http\Controllers\PayrollEmployeeController;
use App\Http\Controllers\PayrollComputationController;
use App\Http\Controllers\PayrollContributionConfigController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\PayrollPayslipController;
use App\Http\Controllers\PayrollFormController;
use App\Http\Controllers\PayrollBatchController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\DeductionTypeController;
use App\Http\Controllers\DashboardController;

// Login page
Route::get('/login', function () {
    return view('includes.login');
})->name('login');

// Login API
Route::post('/api/login', [LoginController::class, 'login'])
    ->name('api.login');

// Register API
Route::post('/api/register', [LoginController::class, 'register'])
    ->name('api.register');

Route::middleware('auth')->group(function () {

    // =========================================================
    // DASHBOARD
    // =========================================================
   Route::get('/dashboard', function () {
        return view('includes.dashboard');
    })->name('dashboard');

    // ✅ Dashboard API — dynamic data base sa role
    Route::get('/api/dashboard', [DashboardController::class, 'index'])
        ->name('api.dashboard');

    // ✅ Shared — audit logs (paginated — para sa modal)
    Route::get('/api/dashboard/audit-logs', [DashboardController::class, 'auditLogs'])
        ->name('api.dashboard.audit-logs');

    // ✅ Shared — summary stats
    Route::get('/api/dashboard/summary', [DashboardController::class, 'summary'])
        ->name('api.dashboard.summary');

    // Auth permissions
    Route::get('/api/auth/permissions', [AuthController::class, 'permissions'])
        ->name('api.auth.permissions');

    // =========================================================
    // EMPLOYEE MASTER
    // =========================================================

    // Employee information page
    Route::get('/employee/employee-info', function () {
        return view('employee.employee-info');
    })->name('employee.info');

    Route::get('/api/employee-master/employment-statuses', [EmployeeMasterController::class, 'employmentStatuses'])
         ->name('api.employee-master.employment-statuses');

    // Employee search
    Route::get('/api/employee-master/search', [EmployeeMasterController::class, 'search'])
        ->name('api.employee-master.search');

    // Employee clients
    Route::get('/api/employee-master/clients', [EmployeeMasterController::class, 'clients'])
        ->name('api.employee-master.clients');

    // Employee details
    Route::get('/api/employee-master/{emp_id}', [EmployeeMasterController::class, 'show'])
        ->name('api.employee-master.show');

    // Employee employment history (paginated, max 10)
    Route::get('/api/employee-master/{emp_id}/employment-history', [EmployeeMasterController::class, 'employmentHistory'])
        ->name('api.employee-master.employment-history');

    // Create employee
    Route::middleware('permission:employee-master.create')
        ->post('/api/employee-master', [EmployeeMasterController::class, 'store'])
        ->name('api.employee-master.store');

    // Update employee
    Route::middleware('permission:employee-master.update')
        ->put('/api/employee-master/{emp_id}', [EmployeeMasterController::class, 'update'])
        ->name('api.employee-master.update');

    // Toggle payroll enrollment (employee_basic_rate.employee_status 0/1)
    Route::middleware('permission:employee-master.update')
        ->patch('/api/employee-master/{emp_id}/payroll-enrollment', [EmployeeMasterController::class, 'togglePayrollEnrollment'])
        ->name('api.employee-master.payroll-enrollment');

    // Archive / Recover employee
    Route::middleware('permission:employee-master.delete')
        ->delete('/api/employee-master/{emp_id}', [EmployeeMasterController::class, 'archive'])
        ->name('api.employee-master.archive');

    Route::get('/employee/employee-batch', function () {
        return view('employee.employee-batch');
    })->name('employee.batch');


      // =========================================================
    // END OF CONTRACT (read-only report)
    // =========================================================

    // Dropdown data: clients, months, years, defaults
    Route::get('/api/end-of-contract/options', [EndContractController::class, 'options'])
        ->name('api.end-of-contract.options');

    // List of employees whose contract ends in the selected month/year
    Route::get('/api/end-of-contract', [EndContractController::class, 'index'])
        ->name('api.end-of-contract.index');

    // Excel export
    Route::get('/api/end-of-contract/export', [EndContractController::class, 'export'])
        ->name('api.end-of-contract.export');
        

    // =========================================================
    // CONTRACT MONITORING
    // =========================================================

    Route::get('/employee/contract-monitoring', function () {
        return view('employee.contract-monitoring');
    })->name('contract.monitoring');

    // =========================================================
    // DTR SUMMARY REPORT
    // =========================================================

    // Client / cut-off / employment status options
    Route::get('/api/dtr-summary/options', [DtrSummaryReportController::class, 'options'])
        ->name('api.dtr-summary.options');

    // Generate DTR Summary (xlsx download)
    Route::middleware('permission:dtr-summary.create')
        ->post('/api/dtr-summary/generate', [DtrSummaryReportController::class, 'generate'])
        ->name('api.dtr-summary.generate'); 

    // =========================================================
    // EMPLOYEE BATCH EXPORT / IMPORT
    // =========================================================

    Route::get('/api/employee-batch/clients',
        [EmployeeBatchController::class, 'getClients']
    )->name('api.employee-batch.clients');

    Route::get('/api/employee-batch/employees',
        [EmployeeBatchController::class, 'getEmployees']
    )->name('api.employee-batch.employees');

    Route::post(
        '/api/employee-batch/review',
        [EmployeeBatchController::class, 'getReviewEmployees']
    )->name('api.employee-batch.review');

    // Export
    Route::middleware('permission:employee-batch.create')
        ->post('/api/employee-batch/export', [EmployeeBatchController::class, 'export'])
        ->name('api.employee-batch.export');

    // Import
    Route::middleware('permission:employee-batch.import')
        ->post('/api/employee-batch/import', [EmployeeBatchController::class, 'import'])
        ->name('api.employee-batch.import');

    // Import template download
    Route::middleware('permission:employee-batch.import')
        ->get('/api/employee-batch/import/template', [EmployeeBatchController::class, 'template'])
        ->name('api.employee-batch.import.template');
    // =========================================================
    // CLIENT MASTER
    // =========================================================

    // Client master page
    Route::get('/employee/client-master', function () {
        return view('employee.client-master');
    })->name('client.master');

    // Client search
    Route::get('/api/client-master/search', [ClientMasterController::class, 'search'])
        ->name('api.client-master.search');

    // Client details
    Route::get(
        '/api/client-master/{client:client_id}',
        [ClientMasterController::class, 'show']
    )->name('api.client-master.show');

    // Create client
    Route::middleware('permission:client-master.create')
        ->post('/api/client-master', [ClientMasterController::class, 'store'])
        ->name('api.client-master.store');

    // Update client
    Route::middleware('permission:client-master.update')
        ->put(
            '/api/client-master/{client:client_id}',
            [ClientMasterController::class, 'update']
        )->name('api.client-master.update');

    // Archive / Recover client
    Route::middleware('permission:client-master.delete')
        ->delete(
            '/api/client-master/{client:client_id}',
            [ClientMasterController::class, 'destroy']
        )->name('api.client-master.destroy');

    // =========================================================
    // DEDUCTION TYPE
    // =========================================================

    // Page
    Route::get('/employee/deduction-type', function () {
        return view('employee.deduction-type');
    })->name('employee.deduction-type');

    // API Routes
    Route::get('/api/deduction-type', [DeductionTypeController::class, 'index'])
        ->name('api.deduction-type.index');

    Route::middleware('permission:deduction-type.create')
        ->post('/api/deduction-type', [DeductionTypeController::class, 'store'])
        ->name('api.deduction-type.store');

    Route::middleware('permission:deduction-type.update')
        ->put('/api/deduction-type/{id}', [DeductionTypeController::class, 'update'])
        ->name('api.deduction-type.update');

    Route::middleware('permission:deduction-type.delete')
        ->delete('/api/deduction-type/{id}', [DeductionTypeController::class, 'destroy'])
        ->name('api.deduction-type.destroy');

    // =========================================================
    // EMPLOYEE DEDUCTION
    // =========================================================

    // Page
    Route::get('/employee/employee-deduction', function () {
        return view('employee.employee-deduction');
    })->name('employee.deduction');

    // Client list (left box)
    Route::get('/api/employee-deduction/clients',
        [EmployeeDeductionController::class, 'clients']
    )->name('api.employee-deduction.clients');

    // Employee list by client (left box, after client click)
    Route::get('/api/employee-deduction/clients/{client_id}/employees',
        [EmployeeDeductionController::class, 'employeesByClient']
    )->name('api.employee-deduction.employees');

    // Global employee search (walang client filter)
    Route::get('/api/employee-deduction/search-employees',
        [EmployeeDeductionController::class, 'searchEmployees']
    )->name('api.employee-deduction.search-employees');

    // Employee details (top box)
    Route::get('/api/employee-deduction/employees/{emp_id}',
        [EmployeeDeductionController::class, 'showEmployee']
    )->name('api.employee-deduction.employee.show');

    // Deduction types
    Route::get('/api/employee-deduction/types',
        [EmployeeDeductionController::class, 'types']
    )->name('api.employee-deduction.types');

    // Deductions by employee
    Route::get('/api/employee-deduction/deductions',
        [EmployeeDeductionController::class, 'index']
    )->name('api.employee-deduction.index');

    // Create deduction
    Route::middleware('permission:employee-deduction.create')
        ->post('/api/employee-deduction/deductions',
            [EmployeeDeductionController::class, 'store']
        )->name('api.employee-deduction.store');

    // Update deduction (e.g., stop / unstop)
    Route::middleware('permission:employee-deduction.update')
        ->put('/api/employee-deduction/deductions/{id}',
            [EmployeeDeductionController::class, 'update']
        )->name('api.employee-deduction.update');

    // Delete deduction
    Route::middleware('permission:employee-deduction.delete')
        ->delete('/api/employee-deduction/deductions/{id}',
            [EmployeeDeductionController::class, 'destroy']
        )->name('api.employee-deduction.destroy');

    // Payment history
    Route::get('/api/employee-deduction/payments',
        [EmployeeDeductionController::class, 'payments']
    )->name('api.employee-deduction.payments');

    // =========================================================
    // EMPLOYEE PAYROLL
    // =========================================================

    // Employee payroll page
    Route::get('/employee/employee-payroll', [PayrollFormController::class, 'index'])
        ->name('employee.payroll');

    // Fetch payroll clients
    Route::get(
        '/api/employee-payroll/clients',
        [ClientPayrollController::class, 'clients']
    )->name('api.employee-payroll.clients');

    // Fetch payroll cutoffs for the selected client
    Route::get(
        '/api/employee-payroll/cutoffs',
        [PayrollCutoffController::class, 'index']
    )->name('api.employee-payroll.cutoffs');

    // Create new payroll cutoff
    Route::middleware('permission:employee-payroll.create')
        ->post(
            '/api/employee-payroll/cutoffs',
            [PayrollCutoffController::class, 'store']
        )->name('api.employee-payroll.cutoffs.store');

    // Close (status=1) or reopen (status=0) a payroll cutoff
    Route::middleware('permission:employee-payroll.update')
        ->patch(
            '/api/employee-payroll/cutoffs/{periodId}/status',
            [PayrollCutoffController::class, 'updateStatus']
        )->whereNumber('periodId')
         ->name('api.employee-payroll.cutoffs.status');

    // ✅ Archive a payroll cutoff (set archived_at = now)
    Route::middleware('permission:employee-payroll.update')
        ->patch(
            '/api/employee-payroll/cutoffs/{periodId}/archive',
            [PayrollCutoffController::class, 'archive']
        )->whereNumber('periodId')
         ->name('api.employee-payroll.cutoffs.archive');

    // Fetch employees with basic rates
    Route::get('/api/employee-payroll/employees',
        [PayrollEmployeeController::class, 'getEmployeesWithBasicRates']
    )->name('payroll.employees');

    // Payroll computation preview
    Route::post(
        '/api/employee-payroll/compute-preview',
        [PayrollComputationController::class, 'preview']
    )->name('payroll.compute.preview');

    // Payroll Configuration page
    Route::get('/employee/payroll-config', function () {
        return view('employee.payroll-config');
    })->name('employee.payroll-config');

    // Retrieve saved payroll
    Route::get(
        '/api/employee-payroll/saved',
        [PayrollComputationController::class, 'getSavedPayroll']
    )->name('payroll.saved');

    // Save payroll and mark as done
    Route::middleware('permission:employee-payroll.update')
        ->post(
            '/api/employee-payroll/save',
            [PayrollComputationController::class, 'save']
        )->name('payroll.save');

    // Reopen payroll (back to pending)
    Route::middleware('permission:employee-payroll.update')
        ->post(
            '/api/employee-payroll/{payrollId}/reopen',
            [PayrollComputationController::class, 'reopen']
        )->name('payroll.reopen');

    // Export payroll report
    Route::get('/api/payroll/report/export', [PayrollReportController::class, 'export'])
        ->name('payroll.report.export');

    // =========================================================
    // PAYROLL PAYSLIP
    // =========================================================

    // Batch payslip: all completed employees in a cutoff, one PDF
    Route::get(
        '/api/employee-payroll/payslips/batch',
        [PayrollPayslipController::class, 'batch']
    )->name('payroll.payslips.batch');

    // Single payslip (JSON preview or PDF download with ?download=1)
    Route::get(
        '/api/employee-payroll/payslips/{payroll:payroll_id}',
        [PayrollPayslipController::class, 'single']
    )->name('payroll.payslips.single');

    // =========================================================
    // PAYROLL CONTRIBUTION CONFIG (SSS, Pag-IBIG, PhilHealth, TAX)
    // =========================================================
    Route::prefix('api/payroll/configuration')->group(function () {
        Route::get('{type}', [PayrollContributionConfigController::class, 'index'])
            ->name('api.payroll.configuration.index');

        Route::middleware('permission:payroll-config.create')
            ->post('{type}', [PayrollContributionConfigController::class, 'store'])
            ->name('api.payroll.configuration.store');

        Route::middleware('permission:payroll-config.update')
            ->put('{type}/{id}', [PayrollContributionConfigController::class, 'update'])
            ->name('api.payroll.configuration.update');

        Route::middleware('permission:payroll-config.delete')
            ->delete('{type}/{id}', [PayrollContributionConfigController::class, 'destroy'])
            ->name('api.payroll.configuration.destroy');

        Route::middleware('permission:payroll-config.update')
            ->post('{type}/compute', [PayrollContributionConfigController::class, 'compute'])
            ->name('api.payroll.configuration.compute');
    });

        // =========================================================
    // BATCH PAYROLL
    // =========================================================

    Route::get('/employee/batch-payroll', function () {
        return view('employee.batch-payroll');
    })->name('employee.batch-payroll');

        // Batch Payroll API
    Route::middleware('permission:employee-payroll.update')
        ->prefix('api/batch-payroll')
        ->controller(PayrollBatchController::class)
        ->group(function () {
            Route::get('employees', 'employees');
            Route::get('template', 'template');
            Route::post('upload', 'upload');
            Route::post('compute', 'compute');
            Route::post('save', 'save');
        });

    // =========================================================
    // SETTINGS
    // =========================================================

    Route::get('/includes/setting', function () {
        return view('includes.setting');
    })->name('setting');

    // Get profile
    Route::get('/api/settings/profile', [SettingController::class, 'profile'])
        ->name('api.settings.profile');

    // Update profile
    Route::middleware('permission:settings.update')
        ->put('/api/settings/profile', [SettingController::class, 'updateProfile'])
        ->name('api.settings.profile.update');

    // Upload profile picture
    Route::middleware('permission:settings.update')
        ->post('/api/settings/profile/picture', [SettingController::class, 'changeProfile'])
        ->name('api.settings.profile.picture.upload');

    // Delete profile picture
    Route::middleware('permission:settings.update')
        ->delete('/api/settings/profile/picture', [SettingController::class, 'deleteProfile'])
        ->name('api.settings.profile.picture.delete');

    // Change password
    Route::middleware('permission:settings.update')
        ->put('/api/settings/password', [SettingController::class, 'changePassword'])
        ->name('api.settings.password.update');

    // =========================================================
    // USER MANAGEMENT
    // =========================================================

    Route::middleware('can:manage-users')->group(function () {

        Route::get('/admin/user-management', [UserManagementController::class, 'index'])
            ->name('UserManagement');

        Route::get('/api/admin/users', [UserManagementController::class, 'users'])
            ->name('api.admin.users');

        Route::get('/api/admin/users/deleted', [UserManagementController::class, 'deletedUsers'])
            ->name('api.admin.users.deleted');

        Route::get('/api/admin/user-types', [UserManagementController::class, 'userTypes'])
            ->name('api.admin.user-types');

        Route::patch('/api/admin/users/{user}/user-type', [UserManagementController::class, 'setUserType'])
            ->name('api.admin.users.user-type');

        Route::delete(
            '/api/admin/users/force-delete/{userId}',
            [UserManagementController::class, 'forceDeleteUser']
        )->name('api.admin.users.force-delete');

        Route::patch(
            '/api/admin/users/{user}/status',
            [UserManagementController::class, 'toggleStatus']
        )->name('api.admin.users.status');

        Route::patch(
            '/api/admin/users/{user}/password',
            [UserManagementController::class, 'resetPassword']
        )->name('api.admin.users.password');

        Route::delete(
            '/api/admin/users/{user}',
            [UserManagementController::class, 'deleteUser']
        )->name('api.admin.users.delete');
    });

    // =========================================================
    // PERMISSION MANAGEMENT (admin UI backend)
    // =========================================================

    Route::middleware('can:manage-users')->group(function () {

        Route::get('/api/admin/permissions/catalog',
            [PermissionController::class, 'catalog'])
            ->name('api.admin.permissions.catalog');

        Route::get('/api/admin/users/{user}/permissions',
            [PermissionController::class, 'forUser'])
            ->name('api.admin.users.permissions');

        Route::patch('/api/admin/users/{user}/permissions',
            [PermissionController::class, 'updateUser'])
            ->name('api.admin.users.permissions.update');
    });

    // =========================================================
    // ROLE MANAGEMENT
    // =========================================================

    Route::middleware('can:manage-roles')->group(function () {

        Route::get('/admin/role-management', [RoleManagementController::class, 'index'])
            ->name('RoleManagement');

        Route::get(
            '/api/admin/role-management/users',
            [RoleManagementController::class, 'users']
        )->name('api.admin.role-management.users');

        Route::get(
            '/api/admin/role-management/roles',
            [RoleManagementController::class, 'roles']
        )->name('api.admin.role-management.roles');

        Route::get(
            '/api/admin/role-management/users/{user}/roles',
            [RoleManagementController::class, 'userRoles']
        )->name('api.admin.role-management.user-roles');

        Route::patch(
            '/api/admin/role-management/users/{user}/roles',
            [RoleManagementController::class, 'updateRole']
        )->name('api.admin.role-management.update-role');
    });

    Route::middleware('can:manage-system-settings')->group(function () {

        Route::get('/admin/system-settings', function () {
            return view('admin.SystemSetting');
        })->name('SystemSettings');

    });

    // =========================================================
    // LOGOUT
    // =========================================================

    Route::post('/api/logout', [AuthController::class, 'logout'])
        ->name('api.logout');
});