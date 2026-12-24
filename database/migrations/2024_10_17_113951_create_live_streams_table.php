<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('live_streams', function (Blueprint $table) {
            $table->id();
            $table->string('ro_name');
            $table->string('wh_name');
            $table->string('static_ip');
            $table->string('username');
            $table->string('password');
            $table->integer('channel');
            $table->integer('total_cameras')->default(0)->after('channel');
        $table->integer('online_cameras')->default(0)->after('total_cameras');
        $table->integer('offline_cameras')->default(0)->after('online_cameras');
        $table->timestamp('last_synced_at')->nullable()->after('offline_cameras');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('live_streams');
    }
};
