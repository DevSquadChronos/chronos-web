<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreCalendarEventTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function eventId(): string
    {
        return (string) $this->route('eventId');
    }

    /**
     * The start of the caller's current calendar day in their own timezone.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->user()->resolvedTimezone())->startOfDay();
    }
}
