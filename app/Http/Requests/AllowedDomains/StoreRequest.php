<?php

declare(strict_types = 1);

namespace App\Http\Requests\AllowedDomains;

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
        return $this->user()->can('manageAllowedDomains', $this->organization());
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
            'default_role' => ['required', 'string'],
            'allow_public' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'domain.regex'  => __('Enter a domain name on its own, such as acme.com — no scheme, no email address, no spaces.'),
            'domain.unique' => __('This domain is already allowed.'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateDefaultRole($validator);
            $this->validatePublicDomain($validator);
        });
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

        $role = $this->string('default_role')->value();

        if ($role === DefaultOrganizationRoles::OWNER) {
            $validator->errors()->add('default_role', __('Members cannot join as an owner.'));

            return;
        }

        $defaultRole = Role::query()->with('rolePermissions')->where('slug', $role)->first();

        if (!$defaultRole instanceof Role) {
            $validator->errors()->add('default_role', __('The selected role is invalid.'));

            return;
        }

        if (!$this->user()->canAssignRole($this->organization(), $defaultRole)) {
            $validator->errors()->add('default_role', __('You cannot let members join with permissions you do not have.'));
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
                __(':domain is a public email domain. Allowing it would let anyone with such an address join this organization.', ['domain' => $domain]),
            );
        }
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
