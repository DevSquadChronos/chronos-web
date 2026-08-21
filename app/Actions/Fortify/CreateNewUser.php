<?php

declare(strict_types = 1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Exceptions\Auth\RegistrationPendingVerification;
use App\Models\User;
use App\Notifications\ExistingAccountRegistrationAttempted;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * @param  array<string, string>  $input
     */
    public function create(array $input): never
    {
        Validator::make($input, [
            ...$this->profileRules(checkEmailUniqueness: false),
            'password' => $this->passwordRules(),
        ])->validate();

        $existingUser = User::query()->where('email', $input['email'])->first();

        if ($existingUser instanceof User) {
            $existingUser->notify(new ExistingAccountRegistrationAttempted());
        } else {
            $user = User::create([
                'name'     => $input['name'],
                'email'    => $input['email'],
                'password' => $input['password'],
            ]);

            $user->sendEmailVerificationNotification();
        }

        throw new RegistrationPendingVerification();
    }
}
