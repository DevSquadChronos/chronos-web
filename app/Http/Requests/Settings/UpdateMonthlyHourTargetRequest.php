<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;

class UpdateMonthlyHourTargetRequest extends StoreMonthlyHourTargetRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('view', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['month' => ['prohibited']] + parent::rules();
    }

    protected function monthKey(): mixed
    {
        return $this->route('month');
    }
}
