<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bullet_cameras', function (Blueprint $t) {
            $t->id();
            $t->foreignId('live_stream_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('camera_detail_id')->nullable()->index();
            $t->unsignedSmallInteger('channel_no');
            $t->string('camera_name')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('model')->nullable();
            $t->string('serial_no')->nullable();
            $t->string('detected_by', 20)->default('model');   // model|name|manual
            $t->boolean('is_online')->nullable();               // null = unknown
            $t->string('status_source', 20)->nullable();        // dvr_state|rtsp
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('last_online_at')->nullable();
            $t->string('last_error')->nullable();
            $t->json('raw')->nullable();
            $t->timestamp('detected_at')->nullable();
            $t->timestamps();

            $t->unique(['live_stream_id', 'channel_no']);
            $t->index(['live_stream_id', 'is_online']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bullet_cameras');
    }
};