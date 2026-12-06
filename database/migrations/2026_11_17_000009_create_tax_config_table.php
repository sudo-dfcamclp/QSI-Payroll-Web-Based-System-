<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_config')) {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE TABLE `tax_config` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pay_frequency`  VARCHAR(20)     NOT NULL DEFAULT 'semi_monthly',
  `tax_code`       VARCHAR(50)     NULL DEFAULT NULL,
  `range_from`     DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `range_to`       DECIMAL(12,2)   NULL DEFAULT NULL,
  `fixed_tax`      DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `rate`           DECIMAL(5,4)    NOT NULL DEFAULT 0.0000,
  `effective_date` DATE            NOT NULL,
  `end_date`       DATE            NULL DEFAULT NULL,
  `is_active`      TINYINT(1)      NOT NULL DEFAULT 1,
  `created_by`     BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by`     BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tax_config_lookup_idx` (`pay_frequency`, `is_active`, `range_from`),
  UNIQUE KEY `tax_config_unique_bracket` (`pay_frequency`, `range_from`, `effective_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_config');
    }
};