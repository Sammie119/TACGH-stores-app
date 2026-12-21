<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stock periods use the same access control as financial years:
 * every role that holds a financial-year permission gets the matching
 * stock-period permission.
 */
return new class extends Migration
{
    private array $map = [
        'view financial years'   => 'view stock periods',
        'manage financial years' => 'manage stock periods',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->map as $source => $target) {
            Permission::firstOrCreate(['name' => $target, 'guard_name' => 'web']);

            Role::whereHas('permissions', fn ($q) => $q->where('name', $source))
                ->get()
                ->each(fn (Role $role) => $role->givePermissionTo($target));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', array_values($this->map))->get()
            ->each(fn (Permission $p) => $p->delete());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
