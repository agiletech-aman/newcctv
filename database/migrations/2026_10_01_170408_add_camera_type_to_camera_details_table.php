<?php

use App\Services\CpPlusCameraClassifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('camera_details', function (Blueprint $t) {
            $t->string('camera_type', 10)->default('unknown')->after('model')->index(); // bullet|dome|unknown
            $t->string('camera_type_by', 10)->nullable()->after('camera_type');         // model|name|manual
        });

        // backfill from model already stored, no device calls
        DB::table('camera_details')->whereNotNull('model')->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $r) {
                    [$type, $by] = CpPlusCameraClassifier::type($r->model, $r->camera_name);
                    DB::table('camera_details')->where('id', $r->id)
                        ->update(['camera_type' => $type, 'camera_type_by' => $by]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('camera_details', function (Blueprint $t) {
            $t->dropIndex(['camera_type']);
            $t->dropColumn(['camera_type', 'camera_type_by']);
        });
    }
};