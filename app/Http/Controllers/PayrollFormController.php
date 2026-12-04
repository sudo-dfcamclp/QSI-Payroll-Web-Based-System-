<?php

namespace App\Http\Controllers;

class PayrollFormController extends Controller
{
    /**
     * Payroll page — `employee.payroll` route.
     * URL: /employee/employee-payroll
     */
    public function index()
    {
        return view('employee.employee-payroll', [
            'fieldTypes'      => $this->fieldTypes(),
            'earningsColumns' => $this->earningsColumns(),
        ]);
    }

    /**
     * Payroll transaction page — `payroll.transaction` route.
     * URL: /employee/payroll-transaction
     */
    public function transaction()
    {
        return view('employee.payroll-transaction', [
            'fieldTypes'      => $this->fieldTypes(),
            'earningsColumns' => $this->earningsColumns(),
        ]);
    }

    /**
     * Field type configuration para sa earnings inputs.
     */
    private function fieldTypes(): array
    {
        return [
            'days'   => ['class' => 'payroll-number', 'min' => 0,        'max' => 31,      'suffix' => 'days', 'prefix' => false],
            'hours'  => ['class' => 'payroll-number', 'min' => 0,        'max' => 744,     'suffix' => 'hrs',  'prefix' => false],
            'money'  => ['class' => 'payroll-money',  'min' => 0,        'max' => 1000000, 'suffix' => '₱',    'prefix' => true],
            'adjust' => ['class' => 'payroll-money',  'min' => -1000000, 'max' => 1000000, 'suffix' => '₱',    'prefix' => true],
        ];
    }

    /**
     * Earnings columns configuration (left + right column groups).
     *
     * Row format: [inputId, label, type, previewId, previewKey, tooltip?]
     */
    private function earningsColumns(): array
    {
        return [
            // ───────────── LEFT COLUMN (15 inputs) ─────────────
            [
                [
                    'title'    => 'Regular & Night Differential',
                    'subtitle' => 'Days worked, overtime, and night shift',
                    'icon'     => 'fa-clock',
                    'rows'     => [
                        ['payrollDaysWorked',             'Days Worked',    'days',  'previewDaysWorked',        'basic_pay'],
                        ['payrollRegularHours',           'Regular OT',     'hours', 'previewRegularOT',         'regular_ot_pay', 'Regular OT (Hours)'],
                        ['payrollNightDiffHours',         'Night Diff.',    'hours', 'previewNightDiff',         'night_diff_pay', 'Night Diff. (Hours)'],
                        ['payrollNightDiffOvertimeHours', 'Night Diff. OT', 'hours', 'previewNightDiffOvertime', 'nd_ot_pay',      'Night Diff. OT (Hours)'],
                    ],
                ],
                [
                    'title'    => 'Rest Day',
                    'subtitle' => 'Rest day, overtime, and night differential',
                    'icon'     => 'fa-bed',
                    'rows'     => [
                        ['payrollRestDayHours',                  'Rest Day',       'hours', 'previewRestDay',                  'rest_day_ot_pay',    'Rest Day (Hours)'],
                        ['payrollRestDayOtHours',                'Rest Day OT',    'hours', 'previewRestDayOT',                'sunday_ot_pay',      'Rest Day OT (Hours)'],
                        ['payrollRestDayNightDiffHours',         'Rest Day ND',    'hours', 'previewRestDayNightDiff',         'rest_day_nd_pay',    'Rest Day ND (Hours)'],
                        ['payrollRestDayNightDiffOvertimeHours', 'Rest Day ND OT', 'hours', 'previewRestDayNightDiffOvertime', 'rest_day_nd_ot_pay', 'Rest Day ND OT (Hours)'],
                    ],
                ],
                [
                    'title'    => 'Special Holiday',
                    'subtitle' => 'Holiday, OT, ND, and rest day combinations',
                    'icon'     => 'fa-star',
                    'rows'     => [
                        ['payrollSpecialHolidayHours',                  'Special Holiday',    'hours', 'previewSpecialHoliday',                 'special_holiday_pay',       'Special Holiday (Hours)'],
                        ['payrollSpecialHolidayOtHours',                'Special Holiday OT', 'hours', 'previewSpecialHolidayOT',               'special_holiday_ot_pay',    'Special Holiday OT (Hours)'],
                        ['payrollSpecialHolidayNightDiffHours',         'Special Holiday ND', 'hours', 'previewSpecialHolidayNightDiff',        'sp_hol_nd_pay',             'Special Holiday ND (Hours)'],
                        ['payrollSpecialHolidayNightDiffOvertimeHours', 'SH ND OT',           'hours', 'previewSpecialHolidayNightDiffOvertime','sp_hol_nd_ot_pay',          'Special Holiday ND OT (Hours)'],
                        ['payrollSpecialHolidayRestDayHours',           'SH + Rest Day',      'hours', 'previewSpecialHolidayRestDay',          'excess_ot_pay',             'Special Holiday + Rest Day'],
                        ['payrollSpecialHolidayRestDayOtHours',         'SH + Rest Day OT',   'hours', 'previewSpecialHolidayRestDayOT',        'excess_sun_special_ot_pay', 'Special Holiday + Rest Day OT'],
                        ['payrollSpecialHolidayRestDayNightDiffHours',  'SH + Rest Day ND',   'hours', 'previewSpecialHolidayRestDayNightDiff', 'sp_hol_rest_day_nd_pay',    'Special Holiday + Rest Day ND'],
                    ],
                ],
            ],

            // ───────────── RIGHT COLUMN (15 inputs) ─────────────
            [
                [
                    'title'    => 'Legal Holiday',
                    'subtitle' => 'Holiday, OT, ND, and rest day combinations',
                    'icon'     => 'fa-flag',
                    'rows'     => [
                        ['payrollLegalHolidayHours',                 'Legal Holiday',    'hours', 'previewLegalHoliday',                 'regular_holiday_pay',     'Legal Holiday (Hours)'],
                        ['payrollLegalHolidayOtHours',               'Legal Holiday OT', 'hours', 'previewLegalHolidayOT',               'regular_holiday_ot_pay',  'Legal Holiday OT (Hours)'],
                        ['payrollLegalHolidayNightDiffHours',        'Legal Holiday ND', 'hours', 'previewLegalHolidayNightDiff',        'leg_hol_nd_pay',          'Legal Holiday ND (Hours)'],
                        ['payrollLegalHolidayRestDayHours',          'LH + Rest Day',    'hours', 'previewLegalHolidayRestDay',          'excess_legal_hol_ot_pay', 'Legal Holiday + Rest Day'],
                        ['payrollLegalHolidayRestDayOtHours',        'LH + Rest Day OT', 'hours', 'previewLegalHolidayRestDayOT',        'excess_sun_legal_ot_pay', 'Legal Holiday + Rest Day OT'],
                        ['payrollLegalHolidayRestDayNightDiffHours', 'LH + Rest Day ND', 'hours', 'previewLegalHolidayRestDayNightDiff', 'leg_hol_rest_day_nd_pay', 'Legal Holiday + Rest Day ND'],
                    ],
                ],
                [
                    'title'    => 'Allowances',
                    'subtitle' => 'Fixed, load, meal, and transportation',
                    'icon'     => 'fa-coins',
                    'rows'     => [
                        ['payrollFixedAllowance',   'Fixed Allowance',       'money', 'previewFixedAllowance',   'allowance'],
                        ['payrollLoadAllowance',    'Load Allowance (L)',    'money', 'previewLoadAllowance',    'load_allow'],
                        ['payrollMealAllowance',    'Meal Allowance (M)',    'money', 'previewMealAllowance',    'meal_allow'],
                        ['payrollTranspoAllowance', 'Transpo Allowance (T)', 'money', 'previewTranspoAllowance', 'transpo_allow'],
                    ],
                ],
                [
                    'title'    => 'Other Pay',
                    'subtitle' => 'Adjustments and encoded amounts',
                    'icon'     => 'fa-hand-holding-dollar',
                    'rows'     => [
                        ['payrollAdjustment',      'Adjustment',             'adjust', 'previewAdjustment', 'salary_adjustment'],
                        ['payrollIncentive',       'Incentive / Remittance', 'money',  'previewIncentive',  'incentive_pay'],
                        ['payrollThirteenthMonth', '13th Month Pay',         'money',  'preview13thMonth',  'thirteenth_month_pay'],
                        ['payrollCommission',      'Commission',             'money',  'previewCommission', 'commission_pay'],
                        ['payrollSil',             'SIL',                    'money',  'previewSil',        'sil_pay', 'SIL (Service Incentive Leave)'],
                    ],
                ],
            ],
        ];
    }
}