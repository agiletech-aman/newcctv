<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_stream_daily_snapshots_02', function (Blueprint $table) {
            // Reading at the moment the most cameras were online that day.
            // NULL = day was recorded before peak tracking existed.
            $table->integer('max_online_cameras')->nullable()->after('offline_cameras');
            $table->integer('max_offline_cameras')->nullable()->after('max_online_cameras');
            $table->integer('max_total_cameras')->nullable()->after('max_offline_cameras');
            $table->dateTime('max_online_at')->nullable()->after('max_total_cameras');
        });
    }

    public function down(): void
    {
        Schema::table('live_stream_daily_snapshots_02', function (Blueprint $table) {
            $table->dropColumn(['max_online_cameras', 'max_offline_cameras', 'max_total_cameras', 'max_online_at']);
        });
    }
};
