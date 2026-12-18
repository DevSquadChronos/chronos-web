<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\Auth\RotateSigningKey;
use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('signing-key:rotate {user? : User id or email} {--all : Rotate the key of every user} {--force : Do not ask for confirmation with --all}')]
#[Description('Rotate the payload signing key of one user or of every user')]
class RotateSigningKeys extends Command
{
    public function handle(RotateSigningKey $rotateSigningKey): int
    {
        $identifier = $this->argument('user');
        $all        = (bool) $this->option('all');

        if (is_null($identifier) === !$all) {
            $this->error('Give exactly one of a user (id or email) or --all.');

            return self::FAILURE;
        }

        return $all ? $this->rotateEveryone() : $this->rotateOne($rotateSigningKey, $identifier);
    }

    private function rotateOne(RotateSigningKey $rotateSigningKey, string $identifier): int
    {
        $user = User::query()
            ->where(is_numeric($identifier) ? 'id' : 'email', $identifier)
            ->first();

        if (!$user instanceof User) {
            $this->error("No user found for [{$identifier}].");

            return self::FAILURE;
        }

        $rotateSigningKey->handle($user);

        $this->info("Rotated the signing key of user {$user->id}. Their next signed request gets one 409 and the app fetches a new key.");

        return self::SUCCESS;
    }

    private function rotateEveryone(): int
    {
        if (!$this->option('force') && !$this->confirm('Rotate the signing key of every user? Each user gets one 409 on the next signed request.')) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        $rotated = SigningKey::query()->delete();

        $this->info("Rotated {$rotated} signing key(s).");

        return self::SUCCESS;
    }
}
