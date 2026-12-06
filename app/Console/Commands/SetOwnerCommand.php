<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\OwnerProvisioner;
use App\Support\PasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class SetOwnerCommand extends Command
{
    protected $signature = 'ppn:set-owner
        {--name= : Full name of the private network owner}
        {--email= : Email address for the single owner account}
        {--password= : Strong password for the single owner account}';

    protected $description = 'Create or update the sole private network owner account (NFR-01 single-user lockdown).';

    public function handle(OwnerProvisioner $provisioner): int
    {
        $existing = User::query()->orderBy('id')->first();
        $defaultName = $existing?->name ?: (string) config('ppn.owner.name', 'Sylvester Eredire');
        $defaultEmail = $existing?->email ?: (string) env('PPN_OWNER_EMAIL', '');

        $name = $this->option('name') ?: $this->ask('Owner full name', $defaultName);
        $email = $this->option('email') ?: $this->ask('Owner email address', $defaultEmail ?: null);

        $password = $this->option('password');
        if ($password === null || $password === '') {
            $password = $this->secret('Owner password ('.PasswordPolicy::description().')');
            $confirmation = $this->secret('Confirm owner password');

            if ($password !== $confirmation) {
                $this->error('Password confirmation does not match.');

                return self::FAILURE;
            }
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
                $this->error($error);
            }

            return self::FAILURE;
        }

        $result = $provisioner->provision(
            (string) $name,
            (string) $email,
            (string) $password
        );

        $action = $result['created'] ? 'created' : 'updated';
        $this->info("Owner account {$action}: {$result['user']->email} (ID: {$result['user']->id})");

        if ($result['tokens_revoked']) {
            $this->warn('Existing API tokens were revoked because credentials changed.');
        }

        return self::SUCCESS;
    }
}
