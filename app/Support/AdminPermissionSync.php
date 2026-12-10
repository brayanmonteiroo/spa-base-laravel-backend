<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\RoleName;
use App\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class AdminPermissionSync
{
    /**
     * Garante que o perfil Administrador tenha todas as permissões do guard web.
     */
    public static function syncAll(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $admin = Role::findOrCreate(RoleName::Admin->value, 'web');
        $admin->syncPermissions(
            Permission::query()->where('guard_name', 'web')->get(),
        );

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Vincula uma permissão recém-criada ao Administrador.
     */
    public static function grant(Permission $permission): void
    {
        if ($permission->guard_name !== 'web') {
            return;
        }

        $admin = Role::findOrCreate(RoleName::Admin->value, 'web');

        if (! $admin->hasPermissionTo($permission)) {
            $admin->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
