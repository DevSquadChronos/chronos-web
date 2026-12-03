<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\SuspiciousActivityPattern;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSuspiciousActivityEventRequest extends FormRequest
{
    private const int MAX_DETAILS = 20;

    private const int MAX_DETAIL_LENGTH = 2048;

    public function authorize(): bool
    {
        return $this->user()->can('store', [SuspiciousActivityEvent::class, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'client_event_id'          => ['required', 'uuid'],
            'pattern'                  => ['required', 'string', Rule::in(array_map(fn(SuspiciousActivityPattern $pattern) => $pattern->value, SuspiciousActivityPattern::reportedDirectly()))],
            'occurred_at'              => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'computer_name'            => ['nullable', 'string', 'max:255'],
            'details'                  => ['nullable', 'array', 'max:' . self::MAX_DETAILS],
            'details.*'                => ['nullable', 'string', 'max:' . self::MAX_DETAIL_LENGTH],
            'details.command'          => ['required_if:pattern,' . SuspiciousActivityPattern::SuspiciousCommand->value, 'string', 'max:' . self::MAX_DETAIL_LENGTH],
            'details.input_type'       => ['nullable', 'in:mouse,keyboard,mouse_and_keyboard'],
            'details.duration_seconds' => ['nullable', 'digits_between:1,6'],
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function clientEventId(): string
    {
        return $this->string('client_event_id')->toString();
    }

    public function computerName(): ?string
    {
        $computerName = $this->validated('computer_name');

        return is_string($computerName) && $computerName !== '' ? $computerName : null;
    }

    public function pattern(): SuspiciousActivityPattern
    {
        return SuspiciousActivityPattern::from($this->string('pattern')->toString());
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->date('occurred_at', 'Y-m-d\TH:i:sP')->toImmutable()->utc();
    }

    /** @return array<string, string|null>|null */
    public function details(): ?array
    {
        /** @var array<string, string|null>|null $details */
        $details = $this->validated('details');

        return $details;
    }
}
