<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JiraConnection> */
class JiraConnectionFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'      => fn() => $this->currentOrganizationId(),
            'connected_by_user_id' => 1,
            'site_url'             => 'https://' . fake()->unique()->domainWord() . '.atlassian.net',
            'email'                => fake()->safeEmail(),
            'api_token'            => 'token-' . fake()->sha256(),
        ];
    }
}
