<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OwnerProvisioner
{
    /**
     * Upsert the sole owner account, enforcing single-user lockdown (NFR-01).
     *
     * @return array{user: User, created: bool, tokens_revoked: bool}
     */
    public function provision(string $name, string $email, string $plainPassword): array
    {
        return DB::transaction(function () use ($name, $email, $plainPassword): array {
            $normalizedEmail = mb_strtolower(trim($email));
            $owner = User::query()->orderBy('id')->first();
            $created = $owner === null;
            $tokensRevoked = false;

            if ($owner === null) {
                $owner = new User;
                $owner->session_timeout_minutes = (int) config('ppn.auth.session_timeout_minutes', 30);
            } else {
                // Enforce single-user invariant by removing any stray user records.
                User::query()->where('id', '!=', $owner->id)->delete();

                $credentialsChanged = $owner->email !== $normalizedEmail
                    || ! Hash::check($plainPassword, $owner->password);

                if ($credentialsChanged) {
                    $owner->apiTokens()->delete();
                    $tokensRevoked = true;
                }
            }

            $owner->forceFill([
                'name' => trim($name),
                'email' => $normalizedEmail,
                'email_verified_at' => $owner->email_verified_at ?? now(),
                'password' => $plainPassword,
            ]);

            $owner->save();

            return [
                'user' => $owner->fresh(),
                'created' => $created,
                'tokens_revoked' => $tokensRevoked,
            ];
        });
    }
}
