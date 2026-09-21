<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Role::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'          => ['required', 'string', 'max:255', $this->uniqueNameRule()],
            'permissions'   => ['array'],
            'permissions.*' => [Rule::enum(OrganizationPermission::class)],
        ];
    }

    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $exists = Role::query()->whereRaw('LOWER(name) = ?', [Str::lower((string) $value)])->exists();

            if ($exists) {
                $fail(__('The name has already been taken.'));
            }
        };
    }
}
