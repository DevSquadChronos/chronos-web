<?php

declare(strict_types = 1);

namespace Database\Seeders\Production;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrganizationsSeeder extends Seeder
{
    private const string NAME = 'DevSquad';

    public function run(): void
    {
        $owner = User::query()->where('email', 'dev@devsquad.com')->firstOrFail();

        $organization = Organization::query()->where('name', self::NAME)->first()
            ?? Organization::create(['name' => self::NAME]);

        if (!$organization->users()->whereKey($owner->id)->exists()) {
            $organization->addOwner($owner);
        }

        $owner->update(['current_organization_id' => $organization->id]);
    }
}
