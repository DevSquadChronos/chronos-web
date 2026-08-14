<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;

test('owner has every organization permission', function () {
    foreach (OrganizationPermission::cases() as $permission) {
        expect(OrganizationRole::Owner->hasPermission($permission))->toBeTrue();
    }
});

test('owner has a human-readable label', function () {
    expect(OrganizationRole::Owner->label())->toBe('Owner');
});
