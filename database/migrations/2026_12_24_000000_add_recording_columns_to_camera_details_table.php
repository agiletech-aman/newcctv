<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('camera_details', function (Blueprint $table) {
            // Range that was searched on the NVR
            $table->dateTime('rec_search_from')->nullable();
            $table->dateTime('rec_search_to')->nullable();
            // Recording found inside that range
            $table->dateTime('rec_from')->nullable();          // first recording start
            $table->dateTime('rec_to')->nullable();            // last recording end
            $table->unsignedInteger('rec_days')->default(0);   // days having any recording
            $table->unsignedInteger('rec_minutes')->default(0);
            $table->unsignedInteger('rec_segments')->default(0);
            // Gaps (missing recording) between rec_from and rec_to
            $table->unsignedInteger('rec_gap_count')->default(0);
            $table->unsignedInteger('rec_gap_minutes')->default(0);
            $table->json('rec_gaps')->nullable();              // [{start, end, minutes}]
            $table->string('rec_status', 20)->nullable();      // ok | no_recording | error
            $table->string('rec_error')->nullable();
            $table->timestamp('rec_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('camera_details', function (Blueprint $table) {
            $table->dropColumn([
                'rec_search_from', 'rec_search_to', 'rec_from', 'rec_to', 'rec_days',
                'rec_minutes', 'rec_segments', 'rec_gap_count', 'rec_gap_minutes',
                'rec_gaps', 'rec_status', 'rec_error', 'rec_checked_at',
            ]);
        });
    }
};
