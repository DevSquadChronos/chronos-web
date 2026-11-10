<?php

declare(strict_types = 1);

namespace App\Exceptions\ExternalApi;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

class PtoAlreadyExists extends RuntimeException
{
    public static function on(User $member, string $localDate): self
    {
        return new self(__(':name already has a PTO on :date.', ['name' => $member->name, 'date' => $localDate]));
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], Response::HTTP_CONFLICT);
    }
}
