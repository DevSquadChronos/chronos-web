<?php

declare(strict_types = 1);

namespace App\Http\Requests\AllowedDomains;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRequest extends FormRequest
{
    private const string HOSTNAME_PATTERN = '/^(?=.{1,253}$)(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/';

    public function authorize(): bool
    {
        if (!$this->user()->can('manageAllowedDomains', $this->organization())) {
            return false;
        }

        if ($this->isCustomRole()) {
            return $this->user()->can('create', Role::class);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $domain = $this->input('domain');

        if (is_string($domain)) {
            $this->merge(['domain' => OrganizationAllowedDomain::normalize($domain)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'domain' => [
                'bail',
                'required',
                'string',
                'max:253',
                'regex:' . self::HOSTNAME_PATTERN,
                Rule::unique(OrganizationAllowedDomain::class)->where('organization_id', $this->organization()->id),
            ],
            'default_role'     => ['required', 'string'],
            'custom_role_name' => ['nullable', 'required_if:default_role,custom', 'string', 'max:255'],
            'permissions'      => ['array'],
            'permissions.*'    => [Rule::enum(OrganizationPermission::class)],
            'allow_public'     => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'domain.regex'  => 'Enter a domain name on its own, such as acme.com — no scheme, no email address, no spaces.',
            'domain.unique' => 'This domain is already allowed.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateDefaultRole($validator);
            $this->validatePublicDomain($validator);
        });
    }

    public function isCustomRole(): bool
    {
        return $this->string('default_role')->value() === 'custom';
    }

    public function normalizedDomain(): string
    {
        return OrganizationAllowedDomain::normalize($this->string('domain')->value());
    }

    private function validateDefaultRole(Validator $validator): void
    {
        if ($validator->errors()->has('default_role')) {
            return;
        }

        if ($this->isCustomRole()) {
            if ($this->array('permissions') === []) {
                $validator->errors()->add('permissions', 'Choose at least one permission for the custom role.');
            }

            return;
        }

        $role = $this->string('default_role')->value();

        if ($role === DefaultOrganizationRoles::OWNER) {
            $validator->errors()->add('default_role', 'Members cannot join as an owner.');

            return;
        }

        if ($role === DefaultOrganizationRoles::CUSTOM || !$this->roleExists($role)) {
            $validator->errors()->add('default_role', 'The selected role is invalid.');
        }
    }

    private function validatePublicDomain(Validator $validator): void
    {
        if ($validator->errors()->has('domain')) {
            return;
        }

        $domain = $this->normalizedDomain();

        if ($this->isPublicDomain($domain) && !$this->boolean('allow_public')) {
            $validator->errors()->add(
                'allow_public',
                "{$domain} is a public email domain. Allowing it would let anyone with such an address join this organization.",
            );
        }
    }

    private function roleExists(string $role): bool
    {
        return $this->organization()->run(fn() => Role::query()->where('slug', $role)->exists());
    }

    private function isPublicDomain(string $domain): bool
    {
        return in_array($domain, config('self_join.public_domains'), strict: true);
    }

    private function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $organization;
    }
}
