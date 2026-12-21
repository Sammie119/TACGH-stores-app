<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stock count report access:
 *  - Stores counts: General Manager and Branch Administrator
 *  - Audit counts:  Auditor
 *  - "Other" department counts: anyone holding either permission
 * Super admin sees everything through Gate::before.
 */
return new class extends Migration
{
    private array $grants = [
        'view stores stock counts' => ['general_manager', 'branch_admin'],
        'view audit stock counts'  => ['auditor'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->grants as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            Role::whereIn('name', $roles)->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', array_keys($this->grants))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
