<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local demo logins, one per role that can sign in. Password for both: "password".
 *
 *   php artisan db:seed --class=DemoUserSeeder
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoUserSeeder will not run in production.');
            return;
        }

        $users = [
            ['email' => 'agent@demo.test', 'first_name' => 'Demo', 'last_name' => 'Agent', 'role_name' => 'agent', 'agency_name' => 'Demo Agency', 'business_registration_number' => 'DEMO-0001'],
            ['email' => 'counselor@demo.test', 'first_name' => 'Demo', 'last_name' => 'Counselor', 'role_name' => 'counselor'],
        ];

        foreach ($users as $attributes) {
            User::withTrashed()->updateOrCreate(
                ['email' => $attributes['email']],
                $attributes + [
                    'password' => 'password', // hashed by the User model's cast
                    'email_verified_at' => now(),
                    'is_terms_and_condition_accepted' => true,
                    'is_active' => true,
                ],
            )->restore();
        }

        $this->command?->info('Demo logins: agent@demo.test / counselor@demo.test (password: password)');
    }
}
