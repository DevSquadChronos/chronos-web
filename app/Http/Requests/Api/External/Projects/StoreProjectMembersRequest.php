<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Projects;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProjectMembersRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_ids'   => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $userIds = $this->input('user_ids');

            if (!is_array($userIds) || $userIds === [] || $validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Organization $organization */
            $organization = tenant();

            $validCount = $organization->users()
                ->wherePivotNull('deactivated_at')
                ->whereIn('users.id', $userIds)
                ->count();

            if ($validCount !== count($userIds)) {
                $validator->errors()->add('user_ids', 'One or more selected members are not active members of this organization.');
            }
        });
    }

    /** @return array<int, int> */
    public function userIds(): array
    {
        /** @var array<int, int> */
        return $this->validated('user_ids');
    }
}
