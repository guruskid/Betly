<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PlanSeeder::class,
            PredictionMarketSeeder::class,
            BookmakerSeeder::class,
            SystemSettingSeeder::class,
            AdminUserSeeder::class,
        ]);

        if (config('football.demo_seed')) {
            $this->call(DemoFootballSeeder::class);
            $this->call(DemoEngagementSeeder::class);
            $this->call(DemoSportsSeeder::class);
        }
    }
}
