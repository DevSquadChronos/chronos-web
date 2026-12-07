<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\TrackingCommandOutcome;
use Illuminate\Validation\Rule;

class CompleteTimerCommandRequest extends TimerCommandRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'outcome' => [
                'required',
                Rule::enum(TrackingCommandOutcome::class)->only(
                    array_filter(TrackingCommandOutcome::cases(), fn(TrackingCommandOutcome $outcome): bool => $outcome->answers($this->command()->action)),
                ),
            ],
        ];
    }

    public function outcome(): TrackingCommandOutcome
    {
        return TrackingCommandOutcome::from($this->string('outcome')->value());
    }
}
