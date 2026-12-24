<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_stream_id')->constrained('live_streams')->cascadeOnDelete();
            $table->unsignedInteger('channel_no'); // 1..N, matches probe ch index
            $table->string('camera_name')->nullable();
            $table->string('device_ip')->nullable();     // remote device ip (DVR RemoteDevice) or proxy addr (NVR)
            $table->string('model')->nullable();
            $table->string('serial_no')->nullable();
            $table->boolean('enabled')->default(false);  // channel enabled/bound on NVR/DVR
            $table->boolean('online')->default(false);   // reachable per NVR/DVR own status, not ffprobe
            $table->string('source')->nullable();         // 'nvr_isapi' | 'dvr_config'
            $table->json('raw_response')->nullable();     // last parsed payload, debug
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['live_stream_id', 'channel_no']); // upsert key
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_details');
    }
};
