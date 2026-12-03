<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Create the client_payroll_config table using the captured MySQL schema.
     *
     * Changes from previous version:
     *  - ECOLA columns REMOVED (ecola_allowance_payment, ecola_taxable,
     *    ecola_on_rest_days, ecola_on_holidays)
     *  - 8 new Night Differential / Premium combo columns ADDED using
     *    SHORT names (nd_* prefix), positioned right after
     *    ot_without_premium_rate:
     *      nd_legal_holiday_rate      = H_ND
     *      nd_special_holiday_rate    = SH_ND
     *      nd_rest_day_ot_rate        = WDO_ND_OT
     *      nd_rest_day_rate           = WDO_ND
     *      nd_overtime_rate           = ND_OT
     *      nd_special_rest_day_rate   = SH_WDO_ND
     *      nd_legal_rest_day_rate     = LH_WDO_ND
     *      nd_special_holiday_ot_rate = SH_NDOT
     *  - CU (Compensatory) intentionally NOT added — computed on the fly,
     *    does not need its own database column.
     *  - Fixed DEFAULT 'NULL' → DEFAULT NULL (was a string literal, not SQL NULL)
     *  - Fixed DEFAULT '''Semi-Monthly''' → DEFAULT 'Semi-Monthly'
     *  - Removed redundant NOT NULL DEFAULT 'NULL' on config_id/client_id
     *  - Added ENGINE, CHARSET, COLLATE for Laravel consistency
     *  - Added ON UPDATE CURRENT_TIMESTAMP on updated_at
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `client_payroll_config` (
  `config_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `client_id` bigint(20) unsigned NOT NULL,
  `payroll_frequency` varchar(30) NOT NULL DEFAULT 'Semi-Monthly',
  `working_days_per_cutoff` decimal(5,2) DEFAULT NULL,
  `working_days_per_year` decimal(6,2) DEFAULT NULL,
  `working_days_per_month` decimal(5,2) DEFAULT NULL,
  `hours_per_day` decimal(5,2) DEFAULT NULL,
  `include_13th_month_pay` tinyint(1) NOT NULL DEFAULT 0,
  `add_13th_month_to_gross_pay` tinyint(1) NOT NULL DEFAULT 0,
  `agency_fee_basis` varchar(50) DEFAULT NULL,
  `agency_rate` decimal(8,4) DEFAULT NULL,
  `client_charge_per_day` decimal(12,2) DEFAULT NULL,
  `tardiness_rate` decimal(8,4) DEFAULT NULL,
  `late_charge_per_minute` decimal(12,2) DEFAULT NULL,
  `regular_overtime_rate` decimal(8,4) DEFAULT NULL,
  `rest_day_rate` decimal(8,4) DEFAULT NULL,
  `rest_day_overtime_rate` decimal(8,4) DEFAULT NULL,
  `special_holiday_rate` decimal(8,4) DEFAULT NULL,
  `legal_holiday_rate` decimal(8,4) DEFAULT NULL,
  `night_differential_rate` decimal(8,4) DEFAULT NULL,
  `special_holiday_overtime_rate` decimal(8,4) DEFAULT NULL,
  `special_holiday_rest_day_rate` decimal(8,4) DEFAULT NULL,
  `special_holiday_rest_day_overtime_rate` decimal(8,4) DEFAULT NULL,
  `legal_holiday_overtime_rate` decimal(8,4) DEFAULT NULL,
  `legal_holiday_rest_day_rate` decimal(8,4) DEFAULT NULL,
  `legal_holiday_rest_day_overtime_rate` decimal(8,4) DEFAULT NULL,
  `ot_without_premium_rate` decimal(8,2) DEFAULT NULL,
  `nd_legal_holiday_rate` decimal(8,4) DEFAULT NULL,
  `nd_special_holiday_rate` decimal(8,4) DEFAULT NULL,
  `nd_rest_day_ot_rate` decimal(8,4) DEFAULT NULL,
  `nd_rest_day_rate` decimal(8,4) DEFAULT NULL,
  `nd_overtime_rate` decimal(8,4) DEFAULT NULL,
  `nd_special_rest_day_rate` decimal(8,4) DEFAULT NULL,
  `nd_legal_rest_day_rate` decimal(8,4) DEFAULT NULL,
  `nd_special_holiday_ot_rate` decimal(8,4) DEFAULT NULL,
  `withhold_tax` tinyint(1) NOT NULL DEFAULT 0,
  `use_fixed_rate_for_tax` tinyint(1) NOT NULL DEFAULT 0,
  `withhold_sss` tinyint(1) NOT NULL DEFAULT 0,
  `half_sss_monthly_basis` tinyint(1) NOT NULL DEFAULT 0,
  `sss_add_on` decimal(12,2) DEFAULT NULL,
  `withhold_philhealth` tinyint(1) NOT NULL DEFAULT 0,
  `philhealth_add_on` decimal(12,2) DEFAULT NULL,
  `withhold_pagibig` tinyint(1) NOT NULL DEFAULT 0,
  `exclude_sss_pagibig_from_tax` tinyint(1) NOT NULL DEFAULT 0,
  `admin_fee` decimal(12,2) DEFAULT NULL,
  `vat` decimal(8,4) DEFAULT NULL,
  `vat_reference` varchar(100) DEFAULT NULL,
  `billing_schedule` varchar(100) DEFAULT NULL,
  `billing_template` varchar(100) DEFAULT NULL,
  `meal_on_bill` tinyint(1) NOT NULL DEFAULT 0,
  `vale_on_bill` tinyint(1) NOT NULL DEFAULT 0,
  `severance_pay` tinyint(1) NOT NULL DEFAULT 0,
  `cutoff_period` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`config_id`),
  UNIQUE KEY `uq_client_payroll_config_client` (`client_id`),
  CONSTRAINT `fk_client_payroll_config_client` FOREIGN KEY (`client_id`) REFERENCES `client_master` (`client_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    /**
     * Drop the client_payroll_config table when rolling back this migration.
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS `client_payroll_config`');
    }
};