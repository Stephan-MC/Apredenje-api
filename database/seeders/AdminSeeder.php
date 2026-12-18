<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! Admin::query()->where('email', 'superadmin@' . config('app.domain'))->exists()) {
            Admin::factory()->superAdmin()->create([
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'email' => 'superadmin@' . config('app.domain'),
            ]);
        }

        if (! Admin::query()->where('email', 'admin@' . config('app.domain'))->exists()) {
            Admin::factory()->create([
                'first_name' => 'System',
                'last_name' => 'Admin',
                'email' => 'admin@' . config('app.domain'),
            ]);
        }

        Admin::factory()->create();
    }
}
