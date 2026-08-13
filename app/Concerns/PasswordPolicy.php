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

        $rule = Password::min($policy['min']);

        match (true) {
            $policy['mixedCase']     => $rule->mixedCase(),
            $policy['letters']       => $rule->letters(),
            $policy['numbers']       => $rule->numbers(),
            $policy['symbols']       => $rule->symbols(),
            $policy['uncompromised'] => $rule->uncompromised(),
            default                  => null,
        };

        return $rule;
    }
}
