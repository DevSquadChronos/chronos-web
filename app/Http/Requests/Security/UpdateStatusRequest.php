<?php

declare(strict_types = 1);

namespace App\Http\Requests\Security;

use App\Enums\SecurityEventStatus;
use App\Models\SuspiciousActivityEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SuspiciousActivityEvent $event */
        $event = $this->route('event');

        return $this->user()->can('update', $event);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(SecurityEventStatus::class)],
        ];
    }

    public function status(): SecurityEventStatus
    {
        /** @var SecurityEventStatus */
        return $this->enum('status', SecurityEventStatus::class);
    }
}
