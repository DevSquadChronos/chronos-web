<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use App\Rules\MatchesOrganizationName;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationDeleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('delete', $organization);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name' => [
                'required',
                'string',
                new MatchesOrganizationName($organization),
            ],
        ];
    }
}
