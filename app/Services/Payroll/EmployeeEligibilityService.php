<?php

namespace App\Services\Payroll;

use App\Models\ClientMaster;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for employee status constants and eligibility filtering
 * (employment_status, employee_basic_rate.employee_status, record status, and client scoping).
 *
 * Modules compose only the filters relevant to their business rules via applyEligibility()
 * or individual apply*() helpers.
 */
class EmployeeEligibilityService
{
    public const EMPLOYMENT_STATUSES = [
        'A' => 'A - Absorb by Client',
        'B' => 'B - Project Based',
        'C' => 'C - Contractual',
        'P' => 'P - Probationary',
        'R' => 'R - Regular',
        'T' => 'T - Terminated',
        'W' => 'W - AWOL',
        'X' => 'X - Resigned',
        'Y' => 'Y - Early EOC',
        'Z' => 'Z - End of Contract',
    ];

    public const INACTIVE_EMPLOYMENT_STATUSES = ['T', 'W', 'X', 'Y', 'Z'];

    public const ACTIVE_EMPLOYEE_STATUS = 1;
    public const INACTIVE_EMPLOYEE_STATUS = 0;

    public const ACTIVE_RECORD_STATUS = 'active';
    public const ARCHIVE_RECORD_STATUS = 'archive';

    /**
     * Normalize an employment status code (trim + uppercase).
     */
    public function normalizeEmploymentStatus(?string $status): string
    {
        return strtoupper(trim((string) ($status ?? '')));
    }

    /**
     * Determine whether an employment status code is considered inactive (T, W, X, Y, Z).
     */
    public function isInactiveEmploymentStatus(?string $status, bool $treatEmptyAsInactive = false): bool
    {
        $code = $this->normalizeEmploymentStatus($status);

        if ($code === '') {
            return $treatEmptyAsInactive;
        }

        return in_array($code, self::INACTIVE_EMPLOYMENT_STATUSES, true);
    }

    /**
     * Resolve display label for an employment status code.
     */
    public function employmentStatusLabel(?string $status): string
    {
        $code = $this->normalizeEmploymentStatus($status);

        return self::EMPLOYMENT_STATUSES[$code] ?? $code;
    }

    /**
     * Build dropdown options for employment status pickers.
     *
     * @return array<int, array{code: string, label: string, is_active: bool}>
     */
    public function employmentStatusOptions(): array
    {
        $data = [];

        foreach (self::EMPLOYMENT_STATUSES as $code => $label) {
            $data[] = [
                'code'      => $code,
                'label'     => $label,
                'is_active' => !$this->isInactiveEmploymentStatus($code),
            ];
        }

        return $data;
    }

    /**
     * Default employee_basic_rate.employee_status value for a newly created employee.
     * Empty or active employment_status defaults to enrolled (1); inactive (T, W, X, Y, Z) defaults to 0.
     */
    public function defaultEmployeeStatusFor(?string $employmentStatus): int
    {
        return $this->isInactiveEmploymentStatus($employmentStatus, treatEmptyAsInactive: false)
            ? self::INACTIVE_EMPLOYEE_STATUS
            : self::ACTIVE_EMPLOYEE_STATUS;
    }

    /**
     * Unified, composable eligibility filter entrypoint.
     *
     * Supported $options:
     *  - client: ClientMaster|int|string|null (optional client filter)
     *  - include_legacy_client: bool (default true; used when client is ClientMaster)
     *  - active_record: bool (default false; filters employee_master.status = 'active')
     *  - active_client: bool (default false; requires related client status = 'active')
     *  - active_employment_status: bool (default true; excludes T, W, X, Y, Z and NULL)
     *  - payroll_enrolled: bool (default true; requires employee_basic_rate.employee_status = 1)
     *  - latest_rate_only: bool (default false; restricts payroll enrollment check to MAX(rate_id))
     *  - table: string (default 'employee_master'; alias/table prefix for column references)
     */
    public function applyEligibility(
        EloquentBuilder|QueryBuilder $query,
        array $options = []
    ): EloquentBuilder|QueryBuilder {
        $table = (string) ($options['table'] ?? 'employee_master');

        if (!empty($options['active_record'])) {
            $this->applyActiveRecord($query, $table);
        }

        if (array_key_exists('client', $options) && $options['client'] !== null && $options['client'] !== '') {
            $this->applyClientScope(
                $query,
                $options['client'],
                (bool) ($options['include_legacy_client'] ?? true),
                $table
            );
        }

        if (!empty($options['active_client']) && $query instanceof EloquentBuilder) {
            $this->applyActiveClientScope($query);
        }

        if ($options['active_employment_status'] ?? true) {
            $this->applyActiveEmploymentStatus($query, $table);
        }

        if ($options['payroll_enrolled'] ?? true) {
            $this->applyPayrollEnrolled(
                $query,
                $table,
                (bool) ($options['latest_rate_only'] ?? false)
            );
        }

        return $query;
    }

    /**
     * Filter to non-archived employee_master records (status = 'active').
     */
    public function applyActiveRecord(
        EloquentBuilder|QueryBuilder $query,
        string $table = 'employee_master'
    ): EloquentBuilder|QueryBuilder {
        return $query->where("{$table}.status", self::ACTIVE_RECORD_STATUS);
    }

    /**
     * Filter to employees with a non-null, active employment_status (excluding T, W, X, Y, Z).
     */
    public function applyActiveEmploymentStatus(
        EloquentBuilder|QueryBuilder $query,
        string $table = 'employee_master'
    ): EloquentBuilder|QueryBuilder {
        $placeholders = implode(', ', array_fill(0, count(self::INACTIVE_EMPLOYMENT_STATUSES), '?'));

        return $query
            ->whereNotNull("{$table}.employment_status")
            ->whereRaw(
                "UPPER(TRIM({$table}.employment_status)) NOT IN ({$placeholders})",
                self::INACTIVE_EMPLOYMENT_STATUSES
            );
    }

    /**
     * Filter to employees enrolled in payroll (employee_basic_rate.employee_status = 1).
     *
     * When $latestRateOnly is true, checks strictly the latest rate_id row per employee.
     * When false, checks whether the employee has an active rate row.
     */
    public function applyPayrollEnrolled(
        EloquentBuilder|QueryBuilder $query,
        string $table = 'employee_master',
        bool $latestRateOnly = false
    ): EloquentBuilder|QueryBuilder {
        if ($latestRateOnly) {
            return $query->whereExists(function ($sub) use ($table) {
                $sub->select(DB::raw(1))
                    ->from('employee_basic_rate')
                    ->whereColumn('employee_basic_rate.emp_id', "{$table}.emp_id")
                    ->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS)
                    ->whereRaw('employee_basic_rate.rate_id = (
                        SELECT MAX(rate_id)
                        FROM employee_basic_rate AS ebr2
                        WHERE ebr2.emp_id = employee_basic_rate.emp_id
                    )');
            });
        }

        if ($query instanceof EloquentBuilder) {
            return $query->whereHas('basicRates', function ($sub) {
                $sub->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS);
            });
        }

        return $query->whereExists(function ($sub) use ($table) {
            $sub->select(DB::raw(1))
                ->from('employee_basic_rate')
                ->whereColumn('employee_basic_rate.emp_id', "{$table}.emp_id")
                ->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS);
        });
    }

    /**
     * Scope employees to a specific client, optionally including legacy_client_id fallback
     * when a ClientMaster instance with a non-empty legacy_client_id is passed.
     */
    public function applyClientScope(
        EloquentBuilder|QueryBuilder $query,
        ClientMaster|int|string $client,
        bool $includeLegacy = true,
        string $table = 'employee_master'
    ): EloquentBuilder|QueryBuilder {
        if ($client instanceof ClientMaster) {
            $hasLegacy = $includeLegacy && trim((string) ($client->legacy_client_id ?? '')) !== '';

            if (!$hasLegacy) {
                return $query->where("{$table}.client_id", $client->client_id);
            }

            return $query->where(function ($q) use ($client, $table) {
                $q->where("{$table}.client_id", $client->client_id)
                    ->orWhere(function ($legacy) use ($client, $table) {
                        $legacy->whereNull("{$table}.client_id")
                            ->where("{$table}.legacy_client_id", $client->legacy_client_id);
                    });
            });
        }

        return $query->where("{$table}.client_id", $client);
    }

    /**
     * Require that the employee's assigned client is active.
     */
    public function applyActiveClientScope(EloquentBuilder $query): EloquentBuilder
    {
        return $query->whereHas('client', function ($q) {
            $q->where('status', self::ACTIVE_RECORD_STATUS);
        });
    }

    /**
     * Constrain an eager-loaded basicRates query to active payroll-enrolled rates.
     */
    public function applyActiveBasicRateConstraint(
        EloquentBuilder|QueryBuilder|Relation $query,
        string $orderByColumn = 'effective_date'
    ): EloquentBuilder|QueryBuilder|Relation {
        return $query
            ->where('employee_basic_rate.employee_status', self::ACTIVE_EMPLOYEE_STATUS)
            ->orderByDesc("employee_basic_rate.{$orderByColumn}");
    }
}
