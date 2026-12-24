<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $usedNames = [];

        DB::table('users')
            ->whereNull('warehouse_id')
            ->whereNotNull('unique_name')
            ->pluck('unique_name')
            ->each(function (string $uniqueName) use (&$usedNames): void {
                $usedNames[$uniqueName] = true;
            });

        DB::table('users')
            ->join('warehouses', 'warehouses.id', '=', 'users.warehouse_id')
            ->select('users.id', 'warehouses.name as warehouse_name')
            ->orderBy('users.id')
            ->get()
            ->each(function ($user) use (&$usedNames): void {
                $baseName = User::uniqueNameFromWarehouse($user->warehouse_name);

                if ($baseName === '') {
                    return;
                }

                $uniqueName = $baseName;
                if (isset($usedNames[$uniqueName])) {
                    $uniqueName .= $user->id;
                }

                while (isset($usedNames[$uniqueName])) {
                    $uniqueName .= '0';
                }

                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['unique_name' => $uniqueName]);

                $usedNames[$uniqueName] = true;
            });
    }

    public function down(): void
    {
        // Existing unique names cannot be reconstructed safely.
    }
};
