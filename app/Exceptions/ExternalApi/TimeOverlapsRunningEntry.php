<?php

declare(strict_types = 1);

namespace App\Exceptions\ExternalApi;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

class TimeOverlapsRunningEntry extends RuntimeException
{
    public const string CODE = 'running_entry_overlaps';

    public static function on(User $member, TimeEntry $running): self
    {
        return new self(__(':name has a timer running since :time that overlaps the time.', [
            'name' => $member->name,
            'time' => $running->started_at->toIso8601ZuluString(),
        ]));
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => self::CODE], Response::HTTP_CONFLICT);
    }
}
