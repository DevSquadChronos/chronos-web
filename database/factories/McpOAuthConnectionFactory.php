<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\McpOAuthConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Laravel\Passport\Database\Factories\ClientFactory;

/** @extends Factory<McpOAuthConnection> */
class McpOAuthConnectionFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'         => User::factory(),
            'client_id'       => ClientFactory::new()->asPublic(),
            'organization_id' => fn() => $this->currentOrganizationId(),
        ];
    }
}
