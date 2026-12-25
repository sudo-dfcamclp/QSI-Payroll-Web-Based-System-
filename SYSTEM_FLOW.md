# QSI Payroll Web-Based System — System Flow & Core Architecture

> **Single Source of Truth** for understanding how the QSI Mini-ERP e-Payroll system works end-to-end—covering the centralized tab workspace, HR/Admin/Payroll integration, centralized audit logging, and the core **Employee Payroll Computation Engine** (`EarningsService`, `DeductionService`, `OtherDeductionService`, and `TaxService`).

---

## 1. System Overview & Tech Stack

- **Backend**: Laravel 12 (PHP `^8.2`), Eloquent ORM + Query Builder, MySQL/MariaDB
- **Frontend**: Blade partials + Tailwind CSS v4 + Vanilla ES Modules (Vite 7) + SweetAlert2
- **Documents & Exports**: `barryvdh/laravel-dompdf` (single & batch PDF payslips), `maatwebsite/excel` & `PhpOffice\PhpSpreadsheet` (batch payroll templates, custom spreadsheet mapping, payroll/DTR/EOC Excel exports)
- **Architecture Style**:
  - **Multi-tab SPA-like workspace** powered by a centralized JavaScript Tab Manager (no full-page reloads while multitasking across modules).
  - **Thin Controllers, Fat Services**: All payroll math, statutory rules, batch processing, and dashboard analytics live in dedicated `app/Services/` classes.
  - **Database-Driven & Effective-Dated Rules**: Tax tables, SSS, PhilHealth, Pag-IBIG, and per-client multipliers/schedules are stored in the database so historical payrolls and backpay always compute using the rules effective for that cutoff period.

---

## 2. High-Level System Flow

```mermaid
flowchart TD
    User["Authenticated User (System / Admin / HR / Payroll)"] --> Shell["App Shell + Tab Manager (tab-manager.js)"]
    Shell --> Perms["GET /api/auth/permissions (permission-manager.js)"]

    Shell --> Dash["Role Dashboard (DashboardController)"]
    Dash --> SysDash["SystemDashboardService (type 2)"]
    Dash --> AdmDash["AdminDashboardService (type 3)"]
    Dash --> HRDash["HRDashboardService (type 4)"]
    Dash --> PayDash["PayrollDashboardService (type 5)"]

    subgraph HR["HR Modules"]
        EmpMaster["Employee Master & Basic Rates"]
        EmpBatch["Employee Batch Import/Export"]
        HRRep["End of Contract & DTR Summary"]
    end

    subgraph Admin["Admin & Config Modules"]
        ClientMaster["Client Master & Client Payroll Config"]
        DedMgmt["Deduction Types & Employee Deductions"]
        GovConfig["Payroll Config (SSS, Pag-IBIG, PhilHealth, Tax)"]
        UserRBAC["User, Role & Permission Management"]
    end

    subgraph Core["CORE: Employee Payroll & Batch Payroll"]
        Cutoffs["Payroll Cutoffs (PayrollPeriod)"]
        CutoffElig["CutoffEmployeeService (Eligible / Pending / Done)"]
        PayCompute["PayrollComputationService"]
        PaySave["PayrollSaveService"]
        BatchPay["Batch Payroll (Template & Column Mapping)"]
        Outputs["PDF Payslips & Excel Payroll Reports"]
    end

    HR --> CutoffElig
    Admin --> PayCompute
    Cutoffs --> CutoffElig --> PayCompute --> PaySave --> Outputs
    BatchPay --> PayCompute
    BatchPay --> PaySave

    HR -.-> Audit["Centralized Audit Logs (Auditable Trait -> audit_logs)"]
    Admin -.-> Audit
    Core -.-> Audit
    Audit --> Dash
```

---

## 3. Centralized Tab Manager & Multitasking Workspace

Instead of reloading the full application when switching modules, the UI operates like an ERP desktop workspace inside `resources/js/components/tab-manager.js`.

### How Tabs Work
1. **Permission Hydration on Boot**:
   - Calls `GET /api/auth/permissions` to fetch `user_id`, `allowed_tabs`, and granular `permissions` (`module.action`).
   - `permission-manager.js` automatically hides/disables DOM elements tagged with `[data-perm]` and `[data-tab]`.
2. **Opening a Module Tab**:
   - Clicking any `.tab-link` intercepts navigation (and blocks middle-click / Ctrl+click new browser tabs).
   - Verifies `isTabAllowed(tabId)`. If already open, activates it without re-fetching.
   - Fetches the Blade partial via `fetch(page, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })` and injects it into `#tab-{tabId}`.
   - Dynamically imports the matching ES module from `PAGE_SCRIPTS` and executes `module.init(panel)`.
3. **State Persistence & UX**:
   - Open tabs and the active tab are persisted per user in `localStorage` (`laravel_epayroll_open_tabs_user_{id}`).
   - Tab order supports **FLIP-animated drag-and-drop** (Dashboard stays pinned).
   - Closing the `employee-payroll` tab automatically clears its `epayroll:module:payroll*` `sessionStorage` keys.
   - Inside `EmployeePayroll`, navigation state (Client List → Cutoff List → Transaction Form) is saved in `sessionStorage` so refreshing restores the exact cutoff screen.

### Registered Tab Modules (`PAGE_SCRIPTS`)
| Tab ID | Module Entry Script | Department / Purpose |
| :--- | :--- | :--- |
| `dashboard` | `employee_script/Dashboard/index.js` | Role-based KPIs, server health, & audit feeds |
| `client-master` | `employee_script/ClientMaster/index.js` | Client records & `client_payroll_config` |
| `employee-info` | `employee_script/EmployeeMaster/index.js` | Employee master records & `employee_basic_rate` |
| `employee-batch` | `employee_script/EmployeeBatch/index.js` | Bulk employee Excel import/export |
| `deduction-type` | `employee_script/DeductionType/index.js` | Master catalog of loan/deduction types |
| `employee-deduction` | `employee_script/EmployeeDeduction/index.js` | Employee loan/deduction schedules & payment history |
| `employee-payroll` | `employee_script/EmployeePayroll/index.js` | **Core single-employee interactive payroll** |
| `batch-payroll` | `employee_script/BatchPayroll/index.js` | **Bulk Excel payroll upload, mapping, compute & save** |
| `payroll-config` | `employee_script/PayrollConfig/index.js` | SSS, Pag-IBIG, PhilHealth, and Tax config tables |
| `contract-monitoring` | `employee_script/HumanResourceReports/index.js` | End of Contract monitoring & DTR Summary generation |
| `user-management` | `admin_script/UserManagement.js` | Users, user types, status, password reset, permissions |
| `role-management` | `admin_script/RoleManagement.js` | User role assignments |
| `system-settings` | `admin_script/SystemSetting/index.js` | System configuration |
| `settings` | `components/setting.js` | Own profile, avatar, and password |

---

## 4. Connected Roles & Department Dashboards

`DashboardController::index()` resolves data dynamically based on `user_type`:

| `user_type` | Role | Backend Service | Key Real-Time Data Served |
| :---: | :--- | :--- | :--- |
| `2` | **Super Admin / System** | `SystemDashboardService` | Active users, MySQL DB size (GB), 24h error count, recent global audit logs, cached server health (CPU, RAM, Disk). |
| `3` | **Admin** | `AdminDashboardService` | Active clients (+ new this month), employees with active deductions, upcoming deductions this month, monthly deduction breakdown by type, Admin audit logs. |
| `4` | **HR** | `HRDashboardService` | Eligible active headcount, new hires this month (`start_contract`), contracts expiring within 30 days, End-of-Contract list (`EndContractService::EOC_CODES`), HR audit logs. |
| `5` | **Payroll** | `PayrollDashboardService` | User's done payrolls & gross total this month, open/overdue cutoffs, active employees per client, cached pending employees (1-min TTL, invalidated on save/close/reopen), last payroll run, Payroll audit logs. |

### How HR & Admin Feed Payroll
- **HR** maintains `employee_master` (employment status, contracts, government IDs) and `employee_basic_rate` (`rate_basis`, `monthly_rate`, `daily_rate`, `hourly_rate`, `allowance`, `ecola_rate`, `ot_no_tax`, `exp_tax`, `employee_status`).
- **Admin** maintains `client_master`, `client_payroll_config` (OT/holiday/ND multipliers, divisors, `cutoff_period`, `withhold_*` flags, `*_deduction_schedule`, `sss_basis_basic_pay`, `exclude_sss_pagibig_from_tax`), `deduction_types`, and `employee_deductions` (recurring loans/balances).
- **Payroll** consumes all of the above in real time when opening a cutoff and computing/saving employee pay.

---

## 5. CORE MODULE: Employee Payroll Computation Flow

### 5.1 End-to-End Interactive Workflow (Frontend → Backend → DB)

```mermaid
sequenceDiagram
    participant UI as Payroll Form (payrollcomputation.js)
    participant Ctrl as PayrollComputationController
    participant Comp as PayrollComputationService
    participant Earn as EarningsService
    participant Ded as DeductionService
    participant Tax as TaxService
    participant Other as OtherDeductionService
    participant Save as PayrollSaveService

    Note over UI: User selects Client -> Cutoff -> Employee
    UI->>Ctrl: GET /api/employee-payroll/employees (via CutoffEmployeeService)
    UI->>Ctrl: GET /api/employee-payroll/saved (if employee is Done/Reopened)

    Note over UI: User edits attendance/hours/allowances or toggles switches (400ms debounce, AbortController)
    UI->>Ctrl: POST /api/employee-payroll/compute-preview
    Ctrl->>Comp: compute(validated)
    Comp->>Earn: 1. compute(inputs, rate, config, ctx)
    Comp->>Ded: 2. compute(rate, config, ctx, gross, basic, period, overrides, inputs, absent, tardy)
    Comp->>Tax: 3. compute(employee, rate, config, period, taxableIncome, otExcluded, data, minWage, ctx)
    Comp->>Other: 4. getForPayroll(empId, clientId, start, end, existingPayrollId)
    Comp->>Comp: 5. mergeOtherDeductions() + total_ded + net_pay
    Comp-->>Ctrl: Full breakdown (earnings, deductions, contributions, summary, switches, debug)
    Ctrl->>Ctrl: Persist switch toggles to employee_payroll_settings (if cutoff open)
    Ctrl-->>UI: JSON Preview -> updates DOM live & fires payroll:computed

    Note over UI: User clicks Save Payroll
    UI->>Ctrl: POST /api/employee-payroll/save
    Ctrl->>Save: save(validated) [DB::transaction + lockForUpdate]
    Save->>Other: restorePreviousPayrollDeductions() (if re-saving)
    Save->>Comp: Recompute full payroll server-side
    Save->>Save: Upsert employee_payroll (with employee & rate snapshots, status='done')
    Save->>Other: applyBalancesAfterPayrollSaved() (decrement balances + insert snapshots)
    Save-->>UI: Saved EmployeePayroll -> fires payroll:saved & refreshes Pending/Done tabs
```

### 5.2 Employee Eligibility & Classification (`CutoffEmployeeService.php`)
Single source of truth used by the Employee Payroll list, Batch Payroll, Cutoff Close/Archive validation, and HR/Payroll dashboards:
- **Eligible Employee**:
  1. Belongs to the client (`client_id`, or legacy fallback via `legacy_client_id`).
  2. `employment_status` is NOT NULL and NOT in `('T', 'W', 'X', 'Y', 'Z')` (terminated/resigned/inactive codes).
  3. Has at least one `employee_basic_rate` row with `employee_status = 1`.
- **Done vs. Pending**:
  - **Done**: Has an `employee_payroll` row for that `period_id` where `payroll_status` is `'done'` (or `NULL` for legacy imported rows).
  - **Pending**: No payroll row yet, OR `payroll_status = 'pending'` (reopened).

### 5.3 Orchestrator (`PayrollComputationService.php`)
`PayrollComputationService::compute(array $data)` coordinates every calculation in a deterministic sequence:

1. **Load Entities**: `EmployeeMaster` (with `basicRates`), `PayrollPeriod`, and `ClientMaster` (with `payrollConfig`). Fails with validation error if `client_payroll_config` is missing.
2. **Resolve Rate & Build Context (`buildContext`)**:
   - Picks latest `employee_basic_rate` ordered by `effective_date DESC`.
   - Resolves `cutoffs` per month: `1` (monthly), `2` (semi-monthly), or `4` (weekly) from `cutoff_period` or `payroll_frequency`.
   - Computes `daily_base` and `hourly_base`:
     - **Monthly basis**: `daily_base = monthly_rate * 12 / monthly_divisor_days` (default `313`), `hourly_base = daily_base / legacy_hours_divisor` (default `8`).
     - **Hourly basis**: `hourly_base = hourly_rate`, `daily_base = hourly_rate`.
     - **Daily basis** (default): `daily_base = daily_rate`, `hourly_base = hourly_rate`.
3. **Resolve Per-Employee Switches**:
   - Five switches: `deduct_sss`, `deduct_pagibig`, `deduct_philhealth`, `deduct_tax` (default `true`), and `deduct_cover_up` (default `false`).
   - If omitted from request inputs, falls back to `employee_payroll_settings` for `(emp_id, period_id, client_id)`.
   - Turning a statutory switch **OFF** (`false`) marks it as a manual override so user-typed EE/ER/WTax amounts are used instead of auto-computation.
4. **Run the 4 Core Services** (detailed in Sections 5.4–5.7).
5. **Compute Final Totals**:
   - `taxable_income = gross_pay` minus `(sss_ee + pagibig_ee + philhealth_ee)` if `config.exclude_sss_pagibig_from_tax` is enabled.
   - `total_deductions = other_deductions + over_under_pay + sss_ee + philhealth_ee + pagibig_ee + wtax`.
   - `net_pay = gross_pay - total_deductions`.

---

### 5.4 Core Service #1: `EarningsService.php`

Computes all gross earnings, premiums, night-differential combos, allowances, special pay items, and attendance deductions.

1. **Basic Pay (`computeBasicPay`)**:
   - `hourly`: `(hours_worked > 0 ? hours_worked : days_present) * hourly_rate`
   - `monthly`: `monthly_rate / max(1, cutoffs)`
   - `daily` (default): `days_present * daily_rate`

2. **Premium Earnings (`computePremiumEarnings`)**:
   Each premium uses `hours * hourly_base * client_payroll_config.{rate_key}` (logs a `RATE_MISSING` warning if a configured rate is `0`/null):
   | Input Field | Client Config Multiplier Key | Output Key |
   | :--- | :--- | :--- |
   | `ot_hrs` | `regular_overtime_rate` | `regular_ot` |
   | `night_diff_ot` | `night_differential_rate` | `night_diff` |
   | `rest_day_ot_hrs` | `rest_day_rate` | `rest_day` |
   | `sunday_ot` | `rest_day_overtime_rate` | `sunday_ot` |
   | `sp_hol_hrs` | `special_holiday_rate` | `special` |
   | `leg_hol_hrs` | `legal_holiday_rate` | `legal` |
   | `sp_hol_ot_hrs` | `special_holiday_overtime_rate` | `special_ot` |
   | `leg_hol_ot_hrs` | `legal_holiday_overtime_rate` | `legal_ot` |
   | `excess_ot_hrs` | `special_holiday_rest_day_rate` | `excess_ot` |
   | `excess_sun_sp_ot_hrs` | `special_holiday_rest_day_overtime_rate` | `excess_sun_special` |
   | `excess_leg_hol_ot_hrs` | `legal_holiday_rest_day_rate` | `excess_legal_hol` |
   | `excess_sun_leg_ot_hrs` | `legal_holiday_rest_day_overtime_rate` | `excess_sun_legal` |
   | `ot_no_prem_hrs` | `ot_without_premium_rate` | `ot_no_premium` |

   *(Note: `ot_no_premium` is computed and returned separately; `premium.total` sums the other 12 premium fields.)*

3. **8 Night-Differential Combinations (`computeNdCombos`)**:
   Uses `hourlyBase` (falls back to `daily_rate / hours_per_day` if `hourly_base` is 0):
   - **Holiday × ND multiplicative combos** (`hourlyBase * rate * night_differential_rate * hours`):
     - `leg_hol_nd_hrs` → `nd_legal_holiday_rate` (fallback: `legal_holiday_rate`)
     - `sp_hol_nd_hrs` → `nd_special_holiday_rate` (fallback: `special_holiday_rate`)
   - **Direct combo multipliers** (`hourlyBase * rate * hours`):
     - `rest_day_nd_ot_hrs` → `nd_rest_day_ot_rate`
     - `rest_day_nd_hrs` → `nd_rest_day_rate`
     - `nd_ot_hrs` → `nd_overtime_rate`
     - `sp_hol_rest_day_nd_hrs` → `nd_special_rest_day_rate`
     - `leg_hol_rest_day_nd_hrs` → `nd_legal_rest_day_rate`
     - `sp_hol_nd_ot_hrs` → `nd_special_holiday_ot_rate`

4. **Allowances, Adjustments & Special Pay**:
   - **Fixed Allowance**: Uses manual `inputs.allowance` if `> 0`; otherwise prorates `rate.allowance` (`÷ 4` weekly, `÷ 2` non-daily; `0` for daily basis).
   - **Total Allowances**: `fixed_allowance + load_allow + meal_allow + transpo_allow`.
   - **Adjustments**: `salary_adj + incentive_pay` (supports negative/signed values).
   - **SIL & Commission**: `sil_pay`, `commission_pay`.
   - **Cover Up (CU)**: Automatic when `deduct_cover_up` checkbox is ON → `daily_rate / hours_per_day` (default `8`), else `0.00`.
   - **13th Month Pay**: Included in `earnings_before_absent_tardy` only when client flag (`add_13th_month_to_gross_pay` / `display_13th_month_pay`) is enabled.

5. **Attendance Deductions & Gross Pay**:
   - `absent_deduction = days_absent * daily_base`
   - `tardy_deduction = tardy_hrs * hourly_base`
   - `earnings_before_absent_tardy = basic_pay + premium.total + nd_combos_total + allowances + adjustments + sil_pay + commission_pay + cover_up_pay + (thirteenthInGross ? thirteenth_month_pay : 0)`
   - **`gross_pay = earnings_before_absent_tardy - absent_deduction - tardy_deduction`**

---

### 5.5 Core Service #2: `DeductionService.php`

Computes dynamic, effective-dated Philippine statutory contributions (`SSS`, `Pag-IBIG`, `PhilHealth`) with per-client schedule controls and manual override support.

#### Cutoff Schedule Resolution (`resolveSchedule`)
Each contribution reads its own schedule from `client_payroll_config` (`sss_deduction_schedule`, `philhealth_deduction_schedule`, `pagibig_deduction_schedule`):
- **`both`** *(default)*: Applies on every cutoff; monthly share is divided by `cutoffs` (`1`, `2`, or `4`).
- **`first`**: Applies only when `period.cutoff_no === 1`; full monthly share (`divisor = 1`, `single = true`).
- **`last`**: Applies only when `period.cutoff_no === cutoffs`; full monthly share (`divisor = 1`, `single = true`).

All table lookups match `period.end_date` against `effective_date` / `end_date` (or `effective_from` / `effective_to`).

#### 1. SSS (`sss_config` / `PayrollSSSConfig`)
- **Basis Priority**:
  1. If `config.sss_basis_basic_pay` is ON → `max(0, basicPay)` (regardless of schedule).
  2. Else if single-cutoff schedule (`first` / `last`) → `monthly_rate` (fallback: `grossPay * cutoffs`).
  3. Else → `grossPay`.
- Finds active bracket where `min_wage <= sssBasis <= max_wage` (ordered by `min_wage DESC`).
- Outputs:
  - `sss_ee = (bracket.ee_share + sss_add_on) / divisor`
  - `sss_er_base = bracket.er_share / divisor`
  - `ecc_er = bracket.ec_share / divisor`
  - `sss_er = sss_er_base + ecc_er`

#### 2. Pag-IBIG (`pagibig_config` / `PayrollPagibigConfig`)
- Starts with `monthly_rate`, optionally adding ECOLA (`ecola_rate * 2` for monthly basis, `ecola_rate * days_per_month` otherwise) unless `pagibig_exclude_ecola` is enabled.
- Looks up active bracket in `pagibig_config` and caps basis at the row's **MFS ceiling** (`bracket.mfs ?? 10000`, supporting 2024 HDMF Circular 460 and historical rates).
- Computes `ee = (cappedBasis * pagibig_ee) / divisor`, `er = (cappedBasis * pagibig_er) / divisor`.
- Preserves legacy compatibility overrides (0.02 ER quirk, `pagibig_fixed_monthly`, `pagibig_fixed_weekly`).

#### 3. PhilHealth (`philhealth_config` / `PayrollPhilhealthConfig`)
- **Contribution Base**:
  - Single-cutoff mode (`first` / `last`): `monthly_rate` (or `grossPay * cutoffs`).
  - Default (`both`): `max(0, grossPay + absentDeduction + tardinessDeduction)`.
- Clamps base between `minimum_salary` (floor) and `maximum_salary` (ceiling, if `> 0`).
- Computes `total = base * premium_rate`, `ee = base * employee_share_rate`, `er = total - ee`.
- Applies `minimum_contribution` / `maximum_contribution` bounds, divides by `divisor`, and adds `config.philhealth_add_on` to EE if configured.

#### 4. Manual Overrides
- When a contribution switch (`deduct_sss`, `deduct_pagibig`, `deduct_philhealth`) is **OFF**, auto-computation is bypassed and `inputs.{sss|pagibig|philhealth}_{ee|er}` values are used directly (`ecc_er = 0.00`).

---

### 5.6 Core Service #3: `TaxService.php`

Database-driven per-cutoff withholding tax computation using `tax_config` (`PayrollTaxConfig`).

1. **Client Gate**: If `config.withhold_tax` is disabled/empty → returns `0.00` with `WITHHOLD_TAX_OFF` debug warning.
2. **Manual Switch**: Handled upstream in `PayrollComputationService`—if `inputs.deduct_tax === false`, skips `TaxService` and returns manual `inputs.wtax`.
3. **Minimum Wage Earner (MWE) Exemption**:
   - Checks `dailyRate` (or `ctx.daily_base` for monthly employees) `< minWageRate`.
   - If MWE and `rate.exp_tax <= 0` → tax-exempt (`0.00` + `TAX_EXEMPT_MWE` warning).
4. **Taxable Base**:
   - Starts from `taxableIncome` (which already excludes EE statutory shares if `config.exclude_sss_pagibig_from_tax` is set).
   - If `rate.ot_no_tax` is enabled, subtracts `regular_ot + sunday_ot`.
   - Clamps at `max(0, taxable)`.
5. **Tax Formula**:
   - **Flat Percent Mode** (`config.tax_percent_flag`): `tax = taxable * (tax_percentage / 100)`.
   - **BIR Table Mode** (`tax_config`):
     - Maps `ctx.cutoffs` → `1: 'monthly'`, `2: 'semi_monthly'`, `4: 'weekly'`.
     - Filters active rows valid on `period.end_date`, selects the **latest `effective_date`** table, then picks the highest `range_from <= taxable`.
     - Formula: **`tax = fixed_tax + (taxable - range_from) * rate`**.
     - If no matching bracket exists → `0.00` + `TAX_NO_BRACKET` warning (never guesses).
   - **Legacy Expected Tax Override**: If `rate.exp_tax > 0` → `tax = monthly_rate * exp_tax / 2`.

---

### 5.7 Core Service #4: `OtherDeductionService.php`

Manages recurring employee loans/deductions (`employee_deductions`), payroll snapshots (`employee_payroll_deductions`), and balance integrity across saves and re-saves.

1. **Retrieving Applicable Deductions (`getForPayroll`)**:
   - Queries active `employee_deductions` (`status = 0`, `payment > 0`) overlapping the cutoff dates:
     - `start_date <= cutoffEnd` AND `end_date >= cutoffStart`.
   - **Virtual Balance Restoration for Previews**: If an `existingPayrollId` exists (e.g., viewing a Done or Reopened payroll), sums its previous `employee_payroll_deductions` snapshot amounts and adds them *virtually* back to `balance` (without touching DB) so previews and re-edits reflect the true available balance.
   - Default deducted amount: `min(snapshot > 0 ? snapshot : payment, payment, effective_balance)`.

2. **Merging DB & Manual Deductions (`PayrollComputationService::mergeOtherDeductions`)**:
   - Deductions with an `id` are validated against the active DB list and capped at `min(balance, payment)` (duplicate IDs or over-limit amounts throw `ValidationException`).
   - Deductions without an `id` are treated as ad-hoc manual deductions (require a non-empty `type` when `amount > 0`).

3. **Transactional Save & Re-Save Lifecycle (`PayrollSaveService` + `OtherDeductionService`)**:
   To prevent double-deductions or race conditions during payroll re-saves, `PayrollSaveService::save()` executes everything inside `DB::transaction()` with row-level `lockForUpdate()`:
   1. **Lock Period & Assert Open**: Locks `payroll_period` and rejects closed cutoffs (`status = 1`).
   2. **Restore Previous Snapshots** (if updating an existing payroll):
      - `restorePreviousPayrollDeductions()` locks old `employee_payroll_deductions`, groups by `employee_deduction_id`, locks each `employee_deductions` row (even if now stopped/inactive), adds the previous amount back to `balance`, and deletes the old snapshots.
   3. **Server-Side Recompute**: Calls `PayrollComputationService::compute()` so saved numbers never trust tampered browser payloads.
   4. **Snapshot & Upsert `employee_payroll`**: Saves computed figures, switches, `payroll_status = 'done'`, plus immutable employee & rate snapshots (`daily_rate_snapshot`, `hourly_rate_snapshot`, `monthly_rate_snapshot`, `employee_name_snapshot`, `sss_no_snapshot`, `philhealth_no_snapshot`, `pagibig_no_snapshot`, `tin_no_snapshot`, `account_no_snapshot`).
   5. **Apply New Balances & Insert Snapshots**:
      - `applyBalancesAfterPayrollSaved()` asserts no stale snapshots remain, locks each active `employee_deductions` row, validates `amount <= min(payment, current_balance)`, subtracts `amount` from `balance`, and inserts new rows into `employee_payroll_deductions`.

---

## 6. Human Resource — Employee Master Flow

Managed via `EmployeeMasterController` (`app/Http/Controllers/EmployeeMasterController.php`), `EmployeeMaster` & `EmployeeBasicRate` models, and the modular JS workspace in `resources/js/employee_script/EmployeeMaster/`.

```mermaid
flowchart LR
    List["Listing View (Search / Sort / Active vs Archive)"] --> Form["Employee Form View (View / Add / Edit + Prev/Next Nav)"]
    ClientPick["Assign Active Client (GET /api/employee-master/clients)"] --> Cfg["Loads client_payroll_config (hours_per_day, working_days_per_month, working_days_per_year)"]
    Cfg --> Rates["Rate Conversion (rates.js preview + server computeRates)"]
    Form --> Save["POST / PUT /api/employee-master (DB::transaction)"]
    Save --> EM["employee_master (Profile, Contracts, Gov IDs, Photo)"]
    Save --> BR["employee_basic_rate (rate_basis, hourly/daily/monthly)"]
    EM -.-> PayElig["Feeds CutoffEmployeeService & HRDashboardService"]
    BR -.-> PayCalc["Feeds PayrollComputationService & EarningsService"]
    EM -.-> Audit["Auto-logged via Auditable trait"]
```

### 6.1 Listing, Search, Sort & Archive/Recover
- **Tokenized Multi-Field Search** (`GET /api/employee-master/search`, 20/page): Splits the query into whitespace tokens and matches across 17 employee fields (`emp_id`, `employee_num`, name parts, `nickname`, `badge_no`, `contact_no`, `phone`, `account_no`, `employment_status`, `position`, `sss_no`, `philhealth_no`, `pagibig_no`, `tin_no`) plus `client.client_name`.
- **Sorting & Status Filter**: Supports `sort` (`name`, `latest`, `oldest`, `letter` with `asc`/`desc`) and `status` (`active` vs `archive`).
- **Archive / Recover Toggle** (`DELETE /api/employee-master/{emp_id}`, requires `employee-master.delete`): Flips `employee_master.status` between `'active'` and `'archive'` without hard-deleting historical payroll links.
- **Permission-Gated Form Modes** (`EmployeeMaster/index.js`): `view` (read-only + Previous/Next record navigation), `add` (`employee-master.create`), and `edit` (`employee-master.update`), with unsaved-change tracking (`hasChanges` / `confirmCancel`).

### 6.2 Employment Status Codes & Payroll Eligibility
Served by `GET /api/employee-master/employment-statuses` and shared across HR, Admin Deductions, and Payroll:

| Code | Label | Active / Eligible for Payroll & Deductions? |
| :---: | :--- | :---: |
| `A` | Absorb by Client | Yes |
| `B` | Project Based | Yes |
| `C` | Contractual | Yes |
| `P` | Probationary | Yes |
| `R` | Regular | Yes |
| `T` | Terminated | **No** (excluded) |
| `W` | AWOL | **No** (excluded) |
| `X` | Resigned | **No** (excluded) |
| `Y` | Early EOC | **No** (excluded) |
| `Z` | End of Contract | **No** (excluded) |

### 6.3 Client-Driven Rate Computation (`rates.js` + `computeRates`)
An employee **must** be assigned to an active client that has a valid `client_payroll_config` (`hours_per_day`, `working_days_per_month`, `working_days_per_year` all `> 0`).
- **Frontend (`EmployeeMaster/rates.js`)**: Selecting a client loads its `payroll_config`. Editing the Daily Rate previews `hourly_rate = daily_rate / hours_per_day` and `monthly_rate = daily_rate * working_days_per_month`, and `buildFormData()` appends the rate fields alongside the employee form & optional `profile_photo`.
- **Server-Side Authoritative Conversion (`EmployeeMasterController::computeRates`)**: Computes all three rates (rounded to 2 decimals) based on the chosen `rate_basis`:
  - **`Hourly`**: `daily_rate = hourly_rate * hours_per_day`, `monthly_rate = hourly_rate * hours_per_day * working_days_per_month`
  - **`Daily`**: `hourly_rate = daily_rate / hours_per_day`, `monthly_rate = daily_rate * working_days_per_month`
  - **`Monthly`**: `daily_rate = (monthly_rate * 12) / working_days_per_year`, `hourly_rate = daily_rate / hours_per_day`

### 6.4 Transactional Save & Connected HR Tools
- **Create / Update** (`POST /api/employee-master`, `PUT /api/employee-master/{emp_id}`): Runs inside `DB::transaction()`—writes `employee_master`, creates or updates the latest `employee_basic_rate` (`latest('rate_id')`), and handles profile photo upload/replacement under `storage/app/public/employee-profile` (max 5 MB, `jpg/jpeg/png/webp`).
- **Upstream HR Connections**:
  - **Employee Batch** (`EmployeeBatchController`, `EmployeeBatchImportService`, `EmployeeBatchExportService`): Bulk Excel import/export of employee records.
  - **Contract Monitoring & DTR Summary** (`EndContractController`/`EndContractService`, `DtrSummaryReportController`/`DtrSummaryReportService`): Reads `start_contract`, `end_contract`, and `employment_status` directly from `employee_master`.

---

## 7. Administration — Employee Deduction Flow

Managed via `DeductionTypeController`, `EmployeeDeductionController`, `LoanAmortService`, `EmployeeDeductions` & `EmployeeDeductionPayment` models, and `resources/js/employee_script/EmployeeDeduction/` + `DeductionType/`.

```mermaid
flowchart TD
    Types["Deduction Types Catalog (deduction_types + is_mandatory_loan)"] --> Modal["Add Deduction Modal (add-deduction.js)"]

    subgraph Browse["Employee Selection (Left Panel)"]
        ClientList["Active Clients (GET /clients)"] --> EmpByClient["Eligible Employees by Client"]
        GlobalSearch["Global Employee Search (GET /search-employees)"] --> EmpInfo["Employee Summary Header (showEmployee)"]
        EmpByClient --> EmpInfo
    end

    EmpInfo --> Modal
    Modal --> CheckType{"is_mandatory_loan?"}
    CheckType -- "Yes (e.g., SSS/Pag-IBIG Loan)" --> Amort["LoanAmortService::computePayment() (loan_amort ÷ 1 / 2 / 4 in integer centavos)"]
    CheckType -- "No (Regular Deduction)" --> Direct["Manual Partial Payment"]

    Amort --> Store["POST /api/employee-deduction/deductions (status=0, balance=total_amount)"]
    Direct --> Store

    Store --> Manage["Employee Deductions List (Update / Stop-Unstop / Delete)"]
    Manage --> PayrollHook["Consumed by OtherDeductionService::getForPayroll()"]
    PayrollHook --> BalanceSync["PayrollSaveService updates balance + employee_payroll_deductions snapshots"]
    Manage --> PayHist["Payment History (GET /payments -> employee_deduction_payments)"]
    Store -.-> Audit["Auto-logged via Auditable trait"]
```

### 7.1 Deduction Types Catalog (`DeductionTypeController`)
- Endpoints: `GET / POST / PUT / DELETE /api/deduction-type` (gated by `deduction-type.{create,update,delete}`).
- Each type has `title` (unique), `description`, `status` (active/inactive), and **`is_mandatory_loan`** (boolean flag that activates Loan Amortization mode in the Employee Deduction UI).
- **Delete Safety**: Deletion is blocked (`400`) if any `employee_deductions` record references the type; models use `withTrashed()` on `deductionType()` so historical deduction and payment records always retain their title.

### 7.2 Browsing & Selecting Eligible Employees
`EmployeeDeductionController` provides two selection flows in the left panel (both paginated at 15/page):
1. **By Client**: `GET /api/employee-deduction/clients` → click client → `GET /api/employee-deduction/clients/{client_id}/employees`.
2. **Global Search**: `GET /api/employee-deduction/search-employees?search=...` (searches across all clients).
- **Shared Eligibility Rule**: Only employees whose `employment_status` is NOT in `['T', 'W', 'X', 'Y', 'Z']` AND whose **latest** `employee_basic_rate` (`MAX(rate_id)`) has `employee_status = 1` are selectable.
- Selecting an employee loads their profile/rate header (`GET /api/employee-deduction/employees/{emp_id}`) and all their deductions (`GET /api/employee-deduction/deductions?emp_id=...`).

### 7.3 Creating Deductions: Mandatory Loan vs. Regular (`store` + `LoanAmortService`)
When Admin clicks **Add Deduction** (`POST /api/employee-deduction/deductions`, requires `employee-deduction.create`):
- **Branch A — Mandatory Loan (`deduction_types.is_mandatory_loan = true`)**:
  - UI dynamically reveals **Repayment Frequency** (`1 = Monthly`, `2 = Semi Monthly`, `4 = Weekly`) and re-labels the input to **Loan Amort** with a live per-cutoff peso preview.
  - Server authoritatively computes per-cutoff `payment` via `LoanAmortService::computePayment(loanAmort, frequency)` using **integer centavos** (`round(round(loanAmort * 100) / frequency, 0, PHP_ROUND_HALF_UP) / 100`) so JS preview and PHP backend match with zero floating-point drift.
- **Branch B — Regular / Non-Loan Deduction (`is_mandatory_loan = false`)**:
  - Uses the manually entered `payment` (partial payment per cutoff); `loan_amort` and `repayment_frequency` are stored as `null`.
- **Initial Record State**: Created inside a DB transaction with `balance = total_amount`, `status = 0` (**active**), `start_date` (required), `end_date` (optional, `>= start_date`), and `entry_by = auth()->id()`.

### 7.4 Lifecycle, Stop/Unstop, Payment History & Payroll Handoff
- **Update / Stop / Unstop** (`PUT /api/employee-deduction/deductions/{id}`, requires `employee-deduction.update`):
  - Supports partial updates (`payment`, `total_amount`, `start_date`, `end_date`, `status`).
  - Toggling `status` (`0 = active`, `1 = stopped`) immediately controls whether payroll picks up the deduction.
- **Delete** (`DELETE /api/employee-deduction/deductions/{id}`, requires `employee-deduction.delete`): Transactional delete, automatically recorded in `audit_logs`.
- **Payment History** (`GET /api/employee-deduction/payments?employee_deduction_id=...`): Loads payment records from `employee_deduction_payments` ordered by `start_date DESC` (also powers `AdminDashboardService::thisMonthDeductions()`).
- **Direct Payroll Integration**:
  - Only rows with `status = 0`, `payment > 0`, and date overlap (`start_date <= cutoffEnd` AND `end_date >= cutoffStart`) are auto-loaded by `OtherDeductionService::getForPayroll()`.
  - When a payroll is saved or re-saved, `PayrollSaveService` atomically restores any prior `employee_payroll_deductions` snapshots, recomputes, decrements `employee_deductions.balance`, and writes fresh snapshots.

---

## 8. Batch Payroll Flow

Powered by `PayrollBatchController`, `PayrollBatchImportService`, and `PayrollBatchMappingService` (`resources/js/employee_script/BatchPayroll/`):

1. **Two Upload Modes** (`POST /api/batch-payroll/upload`):
   - **System Template Mode**: Generated by `GET /api/batch-payroll/template` with a `Payroll` sheet (locked ID/Name columns, unlocked input columns), an `Other Deductions` sheet, and a very-hidden `_meta` sheet storing `[client_id, period_id]`. Detected automatically on upload and validated against client, cutoff, headers, and eligible employees.
   - **Custom Spreadsheet Mapping Mode**: Any `.xlsx` / `.xls` / `.csv` without `_meta` is inspected by `PayrollBatchMappingService::inspect()` (auto-detects header row and sample values). The user maps columns (with optional `minutes` → `÷ 60` or `days` → `× 8` unit conversion and optional `expected_gross` comparison) and submits the mapping to parse.
2. **Batch Preview Compute** (`POST /api/batch-payroll/compute`, up to 50 rows/request):
   - Runs every row through `PayrollComputationService::compute()`, flagging negative net pay and surfacing statutory/tax warnings.
3. **Batch Save** (`POST /api/batch-payroll/save`, up to 25 rows/request):
   - Verifies cutoff is open, skips employees already marked `done`, recomputes server-side, blocks negative net pay, and persists via `PayrollSaveService::save()`.

---

## 9. Centralized Audit Logs

- **Automatic Model Auditing**: `App\Traits\Auditable` hooks Eloquent `created`, `updated`, and `deleted` events, strips timestamps, computes exact `old_values` and `new_values` diffs, and writes via `AuditLog::record()` with `user_id`, `user_name`, `action`, `model`, `model_id`, `description`, `ip_address`, and `user_agent`.
- **Audited Models (13)**:
  `ClientMaster`, `ClientPayrollConfig`, `CutoffConfig`, `DeductionTypes`, `EmployeeDeductions`, `EmployeeDeductionPayments`, `EmployeeMaster`, `EmployeePayroll`, `PayrollPeriod`, `PayrollSSSConfig`, `PayrollPagibigConfig`, `PayrollPhilhealthConfig`, `PayrollTaxConfig`.
- **Viewing Logs**:
  - **System Dashboard**: Global recent logs + paginated modal (`GET /api/dashboard/audit-logs`).
  - **Admin / HR / Payroll Dashboards**: Scoped to actions performed by users of that department's `user_type`, complete with collapsible field-by-field diff viewers.

---

## 10. Key File Reference Index

| Area | Files |
| :--- | :--- |
| **Routing & Permissions** | `routes/web.php`, `config/permissions.php`, `app/Http/Middleware/CheckPermission.php`, `app/Http/Middleware/CheckRole.php` |
| **Tab Workspace & RBAC JS** | `resources/js/components/tab-manager.js`, `resources/js/components/permission-manager.js`, `resources/js/components/localstorage.js` |
| **Core Payroll Computation** | `app/Services/Payroll/PayrollComputationService.php`, `EarningsService.php`, `DeductionService.php`, `TaxService.php`, `OtherDeductionService.php` |
| **Payroll Save & Eligibility** | `app/Services/Payroll/PayrollSaveService.php`, `CutoffEmployeeService.php`, `app/Http/Controllers/PayrollComputationController.php` |
| **Payroll UI Scripts** | `resources/js/employee_script/EmployeePayroll/index.js`, `payrollform.js`, `payrollcomputation.js`, `otherdeduction.js`, `payrollretrieval.js` |
| **HR — Employee Master** | `app/Http/Controllers/EmployeeMasterController.php`, `app/Models/EmployeeMaster.php`, `app/Models/EmployeeBasicRate.php`, `resources/js/employee_script/EmployeeMaster/` |
| **Admin — Employee Deduction** | `app/Http/Controllers/EmployeeDeductionController.php`, `DeductionTypeController.php`, `app/Services/Payroll/LoanAmortService.php`, `app/Models/EmployeeDeductions.php`, `EmployeeDeductionPayments.php`, `resources/js/employee_script/EmployeeDeduction/` |
| **Batch Payroll** | `app/Http/Controllers/PayrollBatchController.php`, `app/Services/Payroll/PayrollBatchImportService.php`, `PayrollBatchMappingService.php`, `resources/js/employee_script/BatchPayroll/` |
| **Reports & Payslips** | `app/Services/Payroll/PayslipService.php`, `PayrollReportService.php`, `EndContractService.php`, `DtrSummaryReportService.php` |
| **Role Dashboards** | `app/Http/Controllers/DashboardController.php`, `app/Services/Dashboard/{System,Admin,HR,Payroll}DashboardService.php` |
| **Audit Logging** | `app/Traits/Auditable.php`, `app/Models/AuditLog.php` |
