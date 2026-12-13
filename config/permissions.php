<?php

return [

    'employee-master' => [
        'label'   => 'Employee Master',
        'actions' => [
            'create' => 'Create Employee',
            'update' => 'Update Employee',
            'delete' => 'Archive / Recover Employee',
        ],
    ],

    'employee-batch' => [
        'label'   => 'Employee Batch',
        'actions' => [
            'create' => 'Export Employee Batch',
            'import' => 'Import Employee Batch',
        ],
    ],   

    'client-master' => [
        'label'   => 'Client Master',
        'actions' => [
            'create' => 'Create Client',
            'update' => 'Update Client',
            'delete' => 'Archive / Recover Client',
        ],
    ],

    'deduction-type' => [
        'label'   => 'Deduction Type',
        'actions' => [
            'create' => 'Create Deduction Type',
            'update' => 'Update Deduction Type',
            'delete' => 'Delete Deduction Type',
        ],
    ],

    'employee-deduction' => [
        'label'   => 'Employee Deduction',
        'actions' => [
            'create' => 'Create Deduction',
            'update' => 'Update / Stop / Unstop Deduction',
            'delete' => 'Delete Deduction',
        ],
    ],

    'employee-payroll' => [
        'label'   => 'Employee Payroll',
        'actions' => [
            'create' => 'Create Cutoff',
            'update' => 'Save Payroll / Close Cutoff / Reopen',
            'delete' => 'Delete Payroll',
        ],
    ],

    'payroll-config' => [
        'label'   => 'Payroll Configuration',
        'actions' => [
            'create' => 'Create Contribution Rule',
            'update' => 'Update Contribution Rule',
            'delete' => 'Delete Contribution Rule',
        ],
    ],

    'dtr-summary' => [
        'label'   => 'DTR Summary Report',
        'actions' => [
            'create' => 'Generate DTR Summary',
        ],
    ],

    'settings' => [
        'label'   => 'Settings',
        'actions' => [
            'update' => 'Update Own Profile / Password',
        ],
    ],

    'user-management' => [
        'label'   => 'User Management',
        'actions' => [
            'manage' => 'Manage Users (full)',
        ],
    ],

    'role-management' => [
        'label'   => 'Role Management',
        'actions' => [
            'manage' => 'Manage Roles (full)',
        ],
    ],

];