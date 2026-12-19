<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'tenant.view.all' => ['Melihat seluruh tenant', 'tenant'],
            'tenant.manage_admins' => ['Mengelola admin tenant', 'tenant'],
            'system.activity.view' => ['Memantau aktivitas sistem', 'system'],
            'tenant.dashboard.view' => ['Mengakses dashboard tenant', 'tenant'],
            'tenant.data.view' => ['Melihat data tenant sendiri', 'tenant'],
            'customer.dashboard.view' => ['Mengakses halaman pelanggan', 'customer'],
            'profile.view' => ['Melihat profil sendiri', 'profile'],
            'profile.update' => ['Mengubah profil sendiri', 'profile'],
        ];

        $permissionModels = [];
        foreach ($permissions as $name => [$displayName, $group]) {
            $permissionModels[$name] = Permission::query()->updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName, 'group_name' => $group]
            );
        }

        $roleDefinitions = [
            'super-admin' => ['Super Admin', 'global', [
                'tenant.view.all',
                'tenant.manage_admins',
                'system.activity.view',
            ]],
            'tenant-admin' => ['Admin Tenant', 'tenant', [
                'tenant.dashboard.view',
                'tenant.data.view',
                'profile.view',
                'profile.update',
            ]],
            'customer' => ['Pelanggan', 'tenant', [
                'customer.dashboard.view',
                'profile.view',
                'profile.update',
            ]],
        ];

        foreach ($roleDefinitions as $name => [$displayName, $scope, $rolePermissions]) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['display_name' => $displayName, 'scope' => $scope]
            );
            $role->permissions()->sync(
                collect($rolePermissions)->map(fn (string $permission) => $permissionModels[$permission]->id)->all()
            );
        }
    }
}
