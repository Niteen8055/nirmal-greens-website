<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const APPROVED_FAILURE_REASONS = [
        'customer_unavailable',
        'customer_refused',
        'address_not_found',
        'other',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver !== 'mysql') {
            throw new RuntimeException(
                "fulfilment schema integrity migration supports only mysql; unsupported driver [{$driver}].",
            );
        }

        $this->validateLegacyAuditPairs();
        $this->validateLegacyFailureReasons();

        $createdAtAltered = false;
        $uniqueIndexApplied = false;
        $foreignKeyApplied = false;
        $checkApplied = false;
        $nullMarkerCreated = false;

        try {
            DB::statement(
                'CREATE TEMPORARY TABLE `tmp_delivery_audits_null_created_at` ('
                .'`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY'
                .') ENGINE=InnoDB',
            );
            $nullMarkerCreated = true;

            DB::statement(
                'INSERT INTO `tmp_delivery_audits_null_created_at` (`id`) '
                .'SELECT `id` FROM `delivery_audits` WHERE `created_at` IS NULL',
            );

            DB::table('delivery_audits')
                ->whereNull('created_at')
                ->update(['created_at' => now()]);

            DB::statement(
                'ALTER TABLE `delivery_audits` MODIFY `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            );
            $createdAtAltered = true;

            Schema::table('deliveries', function (Blueprint $table) {
                $table->unique(
                    ['id', 'delivery_slot_reservation_id'],
                    'deliveries_id_reservation_unique',
                );
            });
            $uniqueIndexApplied = true;

            Schema::table('delivery_audits', function (Blueprint $table) {
                $table->foreign(
                    ['delivery_id', 'delivery_slot_reservation_id'],
                    'delivery_audits_delivery_reservation_foreign',
                )
                    ->references(['id', 'delivery_slot_reservation_id'])
                    ->on('deliveries')
                    ->restrictOnDelete();
            });
            $foreignKeyApplied = true;

            DB::statement(
                'ALTER TABLE `delivery_attempts` '
                .'ADD CONSTRAINT `delivery_attempts_failure_reason_allowed_check` '
                ."CHECK (`failure_reason` IS NULL OR CAST(`failure_reason` AS BINARY) IN (CAST('customer_unavailable' AS BINARY), CAST('customer_refused' AS BINARY), CAST('address_not_found' AS BINARY), CAST('other' AS BINARY)))",
            );
            $checkApplied = true;
        } catch (Throwable $exception) {
            $this->cleanupPartialUp(
                $checkApplied,
                $foreignKeyApplied,
                $uniqueIndexApplied,
                $createdAtAltered,
                $nullMarkerCreated,
            );

            throw $exception;
        }

        try {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `tmp_delivery_audits_null_created_at`');
        } catch (Throwable) {
            // Temporary table disappears with the session.
        }
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `delivery_attempts` '
            .'DROP CHECK `delivery_attempts_failure_reason_allowed_check`',
        );

        Schema::table('delivery_audits', function (Blueprint $table) {
            $table->dropForeign('delivery_audits_delivery_reservation_foreign');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropUnique('deliveries_id_reservation_unique');
        });

        DB::statement(
            'ALTER TABLE `delivery_audits` MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL',
        );
    }

    private function validateLegacyAuditPairs(): void
    {
        $mismatched = DB::table('delivery_audits as audits')
            ->join('deliveries as deliveries', 'deliveries.id', '=', 'audits.delivery_id')
            ->whereNotNull('audits.delivery_id')
            ->whereNotNull('audits.delivery_slot_reservation_id')
            ->whereColumn(
                'audits.delivery_slot_reservation_id',
                '!=',
                'deliveries.delivery_slot_reservation_id',
            )
            ->count();

        if ($mismatched > 0) {
            throw new RuntimeException(
                "Cannot add fulfilment integrity constraints: {$mismatched} delivery audit row(s) reference a mismatched delivery/reservation pair.",
            );
        }
    }

    private function validateLegacyFailureReasons(): void
    {
        $invalid = DB::table('delivery_attempts')
            ->whereNotNull('failure_reason')
            ->pluck('failure_reason')
            ->reject(fn (string $reason): bool => in_array($reason, self::APPROVED_FAILURE_REASONS, true))
            ->unique()
            ->values();

        if ($invalid->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot restrict delivery failure reasons: unsupported legacy value(s) ['
                .$invalid->implode(', ')
                .'].',
            );
        }
    }

    private function cleanupPartialUp(
        bool $checkApplied,
        bool $foreignKeyApplied,
        bool $uniqueIndexApplied,
        bool $createdAtAltered,
        bool $nullMarkerCreated,
    ): void {
        if ($checkApplied) {
            try {
                DB::statement(
                    'ALTER TABLE `delivery_attempts` '
                    .'DROP CHECK `delivery_attempts_failure_reason_allowed_check`',
                );
            } catch (Throwable) {
                // Preserve the original failure.
            }
        }

        if ($foreignKeyApplied) {
            try {
                Schema::table('delivery_audits', function (Blueprint $table) {
                    $table->dropForeign('delivery_audits_delivery_reservation_foreign');
                });
            } catch (Throwable) {
                // Preserve the original failure.
            }
        }

        if ($uniqueIndexApplied) {
            try {
                Schema::table('deliveries', function (Blueprint $table) {
                    $table->dropUnique('deliveries_id_reservation_unique');
                });
            } catch (Throwable) {
                // Preserve the original failure.
            }
        }

        if ($createdAtAltered) {
            try {
                DB::statement(
                    'ALTER TABLE `delivery_audits` MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL',
                );
            } catch (Throwable) {
                // Preserve the original failure.
            }
        }

        if ($nullMarkerCreated) {
            try {
                DB::statement(
                    'UPDATE `delivery_audits` AS audits '
                    .'INNER JOIN `tmp_delivery_audits_null_created_at` AS null_markers '
                    .'ON null_markers.`id` = audits.`id` '
                    .'SET audits.`created_at` = NULL',
                );
            } catch (Throwable) {
                // Preserve the original failure.
            }

            try {
                DB::statement('DROP TEMPORARY TABLE IF EXISTS `tmp_delivery_audits_null_created_at`');
            } catch (Throwable) {
                // Temporary table disappears with the session.
            }
        }
    }
};
