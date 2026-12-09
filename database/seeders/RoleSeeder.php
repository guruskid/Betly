<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::updateOrCreate(
            ['slug' => Role::ADMIN],
            ['name' => 'Administrator', 'description' => 'Full access to platform operations and configuration.'],
        );

        Role::updateOrCreate(
            ['slug' => Role::USER],
            ['name' => 'Member', 'description' => 'Can save predictions, build slips and track performance.'],
        );
    }
}
