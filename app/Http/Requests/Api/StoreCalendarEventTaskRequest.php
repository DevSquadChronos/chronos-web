<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreCalendarEventTaskRequest extends FormRequest
{
    use ResolvesRouteOrganization;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function eventId(): string
    {
        return (string) $this->route('eventId');
    }

    /**
     * The start of the current calendar day in UTC.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfDay();
    }
}
