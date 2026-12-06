<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public static function rule(): Password
    {
        return Password::min(12)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    public static function description(): string
    {
        return 'At least 12 characters containing uppercase, lowercase, a number, and a symbol.';
    }
}
