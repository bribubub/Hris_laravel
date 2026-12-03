<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MasterReferenceSeeder::class,
            HrisInitialSeeder::class,
            ModuleSixToEightSeeder::class,
            ModuleNinePayrollSeeder::class,
            ModuleTenOperationsSeeder::class,
            ModuleElevenPerformanceSeeder::class,
            ModuleTwelveSystemSeeder::class,
        ]);
    }
}
