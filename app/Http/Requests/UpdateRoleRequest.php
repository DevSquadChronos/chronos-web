<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Role $role */
        $role = $this->route('role');

        return $this->user()->can('update', $role);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', $this->uniqueNameRule()],
        ];
    }

    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            /** @var Role $role */
            $role = $this->route('role');

            $exists = Role::query()
                ->whereRaw('LOWER(name) = ?', [Str::lower((string) $value)])
                ->whereKeyNot($role)
                ->exists();

            if ($exists) {
                $fail(__('The name has already been taken.'));
            }
        };
    }
}
