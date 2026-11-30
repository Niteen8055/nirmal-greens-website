<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'customer',
            'super_admin',
            'operations_admin',
            'support_admin',
        ] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
