<?php

declare(strict_types = 1);

namespace App\Concerns;

use Illuminate\Validation\Rules\Password;

final class PasswordPolicy
{
    /**
     * Describe the active password policy so it can be shared with the frontend.
     *
     * @return array{min: int, mixedCase: bool, letters: bool, numbers: bool, symbols: bool, uncompromised: bool}
     */
    public static function describe(): array
    {
        return app()->isProduction()
            ? [
                'min'           => 12,
                'mixedCase'     => true,
                'letters'       => true,
                'numbers'       => true,
                'symbols'       => true,
                'uncompromised' => true,
            ]
            : [
                'min'           => 8,
                'mixedCase'     => false,
                'letters'       => false,
                'numbers'       => false,
                'symbols'       => false,
                'uncompromised' => false,
            ];
    }

    /**
     * Build the Password validation rule for the active policy.
     */
    public static function rule(): Password
    {
        $policy = self::describe();

        return Password::min($policy['min'])
            ->when($policy['mixedCase'], fn(Password $rule): Password => $rule->mixedCase())
            ->when($policy['letters'], fn(Password $rule): Password => $rule->letters())
            ->when($policy['numbers'], fn(Password $rule): Password => $rule->numbers())
            ->when($policy['symbols'], fn(Password $rule): Password => $rule->symbols())
            ->when($policy['uncompromised'], fn(Password $rule): Password => $rule->uncompromised());
    }
}
