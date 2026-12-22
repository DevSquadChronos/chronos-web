<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ResolvesRouteProject;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMembersRequest extends FormRequest
{
    use ResolvesRouteProject;

    public function authorize(): bool
    {
        return $this->user()->can('addMembers', $this->project());
    }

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

            if (!is_array($userIds) || $userIds === []) {
                return;
            }

            /** @var Organization $organization */
            $organization = tenant();

            $validCount = $organization->activeUsers()
                ->whereIn('users.id', $userIds)
                ->count();

            if ($validCount !== count($userIds)) {
                $validator->errors()->add('user_ids', __('One or more selected members are not part of this workspace.'));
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
