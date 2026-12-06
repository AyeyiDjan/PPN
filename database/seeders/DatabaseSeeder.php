<?php

namespace Database\Seeders;

use App\Services\OwnerProvisioner;
use App\Support\PasswordPolicy;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $email = trim((string) env('PPN_OWNER_EMAIL', ''));
        $password = (string) env('PPN_OWNER_PASSWORD', '');
        $name = trim((string) env('PPN_OWNER_NAME', config('ppn.owner.name', 'Sylvester Eredire')));

        if ($email === '' || $password === '') {
            $this->command?->info('Skipping owner seeding: set PPN_OWNER_EMAIL and PPN_OWNER_PASSWORD in .env or run `php artisan ppn:set-owner`.');

            return;
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', PasswordPolicy::rule()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->command?->error($error);
            }

            return;
        }

        $result = app(OwnerProvisioner::class)->provision($name, $email, $password);
        $this->command?->info("Owner account provisioned: {$result['user']->email}");
    }
}
