<?php

declare(strict_types = 1);

namespace App\Exceptions\ExternalApi;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

class TimeOverlapsPto extends RuntimeException
{
    public const string CODE = 'overlaps_pto';

    public static function on(User $member, TimeEntry $pto): self
    {
        return new self(__(':name has a PTO on :date that overlaps the time. A PTO is locked and cannot be overwritten.', [
            'name' => $member->name,
            'date' => $pto->started_at->toIso8601ZuluString(),
        ]));
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => self::CODE], Response::HTTP_CONFLICT);
    }
}
