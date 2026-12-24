<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE `live_stream_daily_snapshots`
             ADD PRIMARY KEY (`id`),
             MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
             ADD UNIQUE KEY `live_stream_daily_snapshots_stream_date_unique`
                 (`live_stream_id`, `snapshot_date`)'
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE `live_stream_daily_snapshots`
             DROP INDEX `live_stream_daily_snapshots_stream_date_unique`'
        );

        DB::statement(
            'ALTER TABLE `live_stream_daily_snapshots`
             MODIFY `id` BIGINT UNSIGNED NOT NULL'
        );

        DB::statement(
            'ALTER TABLE `live_stream_daily_snapshots`
             DROP PRIMARY KEY'
        );
    }
};
