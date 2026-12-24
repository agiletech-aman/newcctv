<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_stream_daily_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('live_stream_id');
            $table->date('snapshot_date');
            $table->integer('total_cameras')->default(0);
            $table->integer('online_cameras')->default(0);
            $table->integer('offline_cameras')->default(0);
            $table->timestamps();

            $table->foreign('live_stream_id')->references('id')->on('live_streams')->onDelete('cascade');
            $table->unique(['live_stream_id', 'snapshot_date']);
            $table->index('snapshot_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_stream_daily_snapshots');
    }
};
