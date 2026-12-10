<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $memberRole = Role::where('slug', Role::USER)->firstOrFail();

        User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@betly.test')],
            [
                'name' => env('ADMIN_NAME', 'Betly Administrator'),
                'username' => 'admin',
                'password' => Hash::make(env('ADMIN_PASSWORD', 'Admin@12345')),
                'role_id' => $adminRole->id,
                'email_verified_at' => now(),
                'status' => 'active',
            ],
        );

        // Never create the well-known demo account on a production database.
        // FOOTBALL_DEMO_SEED is true only for local/test environments.
        if (config('football.demo_seed')) {
            User::firstOrCreate(
                ['email' => 'demo@betly.test'],
                [
                    'name' => 'Demo Analyst',
                    'username' => 'demo',
                    'password' => Hash::make('Demo@12345'),
                    'role_id' => $memberRole->id,
                    'email_verified_at' => now(),
                    'status' => 'active',
                ],
            );
        }
    }
}
