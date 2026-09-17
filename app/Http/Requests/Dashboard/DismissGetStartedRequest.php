<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class DismissGetStartedRequest extends FormRequest
{
    public function authorize(ResolveGetStartedChecklist $checklist): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $this->user();

        return $checklist->isDismissableBy($user, $organization);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
