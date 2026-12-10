<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Models\Role;
use App\Support\AdminPermissionSync;
use Spatie\Permission\Models\Permission;

it('vincula automaticamente novas permissões ao administrador', function (): void {
    $permission = Permission::create([
        'name' => 'demo.auto-grant',
        'guard_name' => 'web',
    ]);

    $admin = Role::findByName(RoleName::Admin->value, 'web');

    expect($admin->hasPermissionTo($permission))->toBeTrue();
});

it('sincroniza todas as permissões web no perfil administrador', function (): void {
    Permission::create([
        'name' => 'demo.sync-all',
        'guard_name' => 'web',
    ]);

    AdminPermissionSync::syncAll();

    $admin = Role::findByName(RoleName::Admin->value, 'web');
    $webPermissions = Permission::query()->where('guard_name', 'web')->pluck('name');

    expect($admin->permissions()->pluck('name')->sort()->values()->all())
        ->toEqual($webPermissions->sort()->values()->all());
});
