<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['email_verified_at' => 'datetime'];

    public static function uniqueNameFromWarehouse(string $warehouseName): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $warehouseName));
    }

    // ─── Relationships ──────────────────────────────────────────────────────────

    public function region()
    {
        return $this->belongsTo(Region::class, 'region_id', 'id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }



    // ─── Spatie Helpers ─────────────────────────────────────────────────────────

    public static function getpermissionGroups()
    {
        return DB::table('permissions')
            ->select('group_name')
            ->groupBy('group_name')
            ->get();
    }

    public static function getpermissionByGroupName($group_name)
    {
        return DB::table('permissions')
            ->select('name', 'id')
            ->where('group_name', $group_name)
            ->get();
    }

    public static function roleHasPermissions($role, $permissions)
    {
        foreach ($permissions as $permission) {
            if (!$role->hasPermissionTo($permission->name)) {
                return false;
            }
        }
        return true;
    }

    // ─── Role-based Landing ─────────────────────────────────────────────────────
    public function getRoSlug(): ?string
    {
        return $this->region?->ro_slug;
    }

    public function getWhSlug(): ?string
    {
        return $this->warehouse?->wh_slug;
    }

    public function landingRoute(): string
    {
        if ($this->hasRole('SuperAdmin')) {
            return 'all.user';
        }

        if ($this->hasRole(['CorporateOffice', 'Railtel'])) {
            return 'cwc.region';
        }

        if ($this->hasRole('RegionalManager')) {
            return $this->getRoSlug() ? 'cwc.warehouse' : 'cwc.region';
        }

        if ($this->hasRole('WarehouseManager')) {
            return $this->getWhSlug() ? 'cwc.links' : 'cwc.region';
        }

        return 'cwc.region';
    }

    public function landingRouteParams(): array
    {
        if ($this->hasRole('RegionalManager')) {
            $slug = $this->getRoSlug();
            return $slug ? ['slug' => $slug] : [];
        }

        if ($this->hasRole('WarehouseManager')) {
            $slug = $this->getWhSlug();
            return $slug ? ['slug' => $slug] : [];
        }

        return [];
    }
}
