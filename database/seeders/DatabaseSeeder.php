<?php

namespace Database\Seeders;

use App\Models\BusinessAccount;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Only what the platform needs to start. No demo events: analytics show real data only. */
    public function run(): void
    {
        BusinessAccount::query()->firstOrCreate([], ['name' => 'Default', 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT']);
    }
}
