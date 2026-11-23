<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use IntlTimeZone;

class OrganizationTimezoneUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('updateTimezone', $organization);
    }

    /**
     * Browsers list some zones by their legacy ICU alias (Asia/Calcutta,
     * Europe/Kiev, ...), which the timezone rule rejects. Map those to the
     * current IANA identifier before validating.
     */
    protected function prepareForValidation(): void
    {
        $timezone = $this->input('timezone');

        if (!is_string($timezone) || $timezone === '' || in_array($timezone, DateTimeZone::listIdentifiers(), true) || !class_exists(IntlTimeZone::class)) {
            return;
        }

        $canonical = IntlTimeZone::getIanaID($timezone);

        if (is_string($canonical) && in_array($canonical, DateTimeZone::listIdentifiers(), true)) {
            $this->merge(['timezone' => $canonical]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'timezone'],
        ];
    }

    public function timezone(): string
    {
        return (string) $this->validated('timezone');
    }
}
