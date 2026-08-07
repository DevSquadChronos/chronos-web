<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\Permission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;

beforeEach(function () {
    seedPermissions();
});

describe('UsersController::index', function () {
    test('guests cannot list users', function () {
        get(route('admin.users.index'))
            ->assertRedirect(route('login'));
    });

    test('regular users cannot list users', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->get(route('admin.users.index'))
            ->assertForbidden();
    });

    test('admin can list users', function () {
        $admin = User::factory()->asAdmin()->create();
        User::factory()->count(3)->create();

        actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('admin/users/index')
                    ->has('users')
                    ->has('permissions')
                    ->has('filters')
            );
    });

    test('admin can search users by name', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create(['name' => 'Unique Search Name']);

        User::factory()->count(5)->create();

        actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'Unique Search Name']))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('admin/users/index')
                    ->where('users.data.0.name', 'Unique Search Name')
                    ->where('users.total', 1)
                    ->where('filters.search', 'Unique Search Name')
            );
    });

    test('admin can search users by email', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create(['email' => 'findme@example.com']);

        User::factory()->count(3)->create();

        actingAs($admin)
            ->get(route('admin.users.index', ['search' => 'findme@example.com']))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page->where('users.total', 1)
            );
    });

    test('admin can sort users by name ascending', function () {
        $admin = User::factory()->asAdmin()->create();
        User::factory()->create(['name' => 'Zara']);
        User::factory()->create(['name' => 'Aaron']);

        actingAs($admin)
            ->get(route('admin.users.index', ['sort_by' => 'name', 'sort_dir' => 'asc']))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->component('admin/users/index')
                    ->where('filters.sort_by', 'name')
                    ->where('filters.sort_dir', 'asc')
            );
    });

    test('index rejects invalid sort_by values', function () {
        $admin = User::factory()->asAdmin()->create();

        actingAs($admin)
            ->get(route('admin.users.index', ['sort_by' => 'invalid_column']))
            ->assertSessionHasErrors('sort_by');
    });

    test('index rejects invalid sort_dir values', function () {
        $admin = User::factory()->asAdmin()->create();

        actingAs($admin)
            ->get(route('admin.users.index', ['sort_dir' => 'invalid']))
            ->assertSessionHasErrors('sort_dir');
    });

    test('index paginates users', function () {
        $admin = User::factory()->asAdmin()->create();
        User::factory()->count(15)->create();

        actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(
                fn(Assert $page) => $page
                    ->where('users.per_page', 10)
                    ->where('users.total', 16)
            );
    });

    test('user data does not expose password or secrets', function () {
        $admin = User::factory()->asAdmin()->create();
        User::factory()->create();

        $props = actingAs($admin)
            ->get(route('admin.users.index'))
            ->inertiaProps('users.data');

        expect(collect($props)->pluck('password')->filter()->isEmpty())->toBeTrue()
            ->and(collect($props)->pluck('two_factor_secret')->filter()->isEmpty())->toBeTrue()
            ->and(collect($props)->pluck('remember_token')->filter()->isEmpty())->toBeTrue();
    });
});

describe('UsersController::update', function () {
    test('admin can update a user', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name'  => 'Updated Name',
                'email' => 'updated@example.com',
            ])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success')
            ->assertInertiaFlash('toast.message', 'User updated.');

        expect($target->refresh()->name)->toBe('Updated Name')
            ->and($target->refresh()->email)->toBe('updated@example.com');
    });

    test('update requires name', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name'  => '',
                'email' => 'valid@example.com',
            ])
            ->assertSessionHasErrors('name');
    });

    test('update requires valid email', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name'  => 'Name',
                'email' => 'not-an-email',
            ])
            ->assertSessionHasErrors('email');
    });

    test('update rejects duplicate email from another user', function () {
        $admin  = User::factory()->asAdmin()->create();
        $other  = User::factory()->create(['email' => 'taken@example.com']);
        $target = User::factory()->create();

        actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name'  => 'Name',
                'email' => 'taken@example.com',
            ])
            ->assertSessionHasErrors('email');
    });

    test('update allows same email for same user', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create(['email' => 'same@example.com']);

        actingAs($admin)
            ->patch(route('admin.users.update', $target), [
                'name'  => 'Updated',
                'email' => 'same@example.com',
            ])
            ->assertSessionHasNoErrors();
    });

    test('regular user cannot update another user', function () {
        $user   = User::factory()->create();
        $target = User::factory()->create();

        actingAs($user)
            ->patch(route('admin.users.update', $target), [
                'name'  => 'Hacked',
                'email' => 'hacked@example.com',
            ])
            ->assertForbidden();
    });
});

describe('UsersController::updatePermissions', function () {
    test('admin can update user permissions', function () {
        $admin      = User::factory()->asAdmin()->create();
        $target     = User::factory()->create();
        $permission = Permission::where('name', Can::AccessAdmin->value)->first();

        actingAs($admin)
            ->put(route('admin.users.permissions', $target), [
                'permissions' => [$permission->id],
            ])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success')
            ->assertInertiaFlash('toast.message', 'Permissions updated.');

        expect($target->refresh()->hasPermissionTo(Can::AccessAdmin))->toBeTrue();
    });

    test('admin can revoke all user permissions', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->can(Can::AccessAdmin)->create();

        actingAs($admin)
            ->put(route('admin.users.permissions', $target), [
                'permissions' => [],
            ])
            ->assertRedirect();

        expect($target->refresh()->hasPermissionTo(Can::AccessAdmin))->toBeFalse();
    });

    test('updatePermissions rejects non-existent permission ids', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->put(route('admin.users.permissions', $target), [
                'permissions' => [99999],
            ])
            ->assertSessionHasErrors('permissions.0');
    });

    test('updatePermissions rejects non-integer permission ids', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->put(route('admin.users.permissions', $target), [
                'permissions' => ['not-an-integer'],
            ])
            ->assertSessionHasErrors('permissions.0');
    });

    test('regular user cannot update permissions', function () {
        $user   = User::factory()->create();
        $target = User::factory()->create();

        actingAs($user)
            ->put(route('admin.users.permissions', $target), [
                'permissions' => [],
            ])
            ->assertForbidden();
    });
});

describe('UsersController::impersonate', function () {
    test('user with impersonate permission can impersonate a verified user', function () {
        $admin  = User::factory()->can([Can::AccessAdmin, Can::Impersonate])->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->post(route('admin.users.impersonate', $target))
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast.type', 'success');

        expect(session('impersonate'))->toBe($target->id)
            ->and(session('impersonator'))->toBe($admin->id);
    });

    test('cannot impersonate an unverified user', function () {
        $admin  = User::factory()->can([Can::AccessAdmin, Can::Impersonate])->create();
        $target = User::factory()->unverified()->create();

        actingAs($admin)
            ->post(route('admin.users.impersonate', $target))
            ->assertForbidden();
    });

    test('user without impersonate permission cannot impersonate', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($admin)
            ->post(route('admin.users.impersonate', $target))
            ->assertForbidden();
    });

    test('regular user cannot impersonate', function () {
        $user   = User::factory()->create();
        $target = User::factory()->create();

        actingAs($user)
            ->post(route('admin.users.impersonate', $target))
            ->assertForbidden();
    });
});

describe('UsersController::stopImpersonation', function () {
    test('impersonator can stop impersonation and return to their account', function () {
        $admin  = User::factory()->asAdmin()->create();
        $target = User::factory()->create();

        actingAs($target)
            ->withSession([
                'impersonate'  => $target->id,
                'impersonator' => $admin->id,
            ])
            ->delete(route('admin.impersonation.stop'))
            ->assertRedirect(route('admin.users.index'));

        expect(auth()->id())->toBe($admin->id)
            ->and(session('impersonate'))->toBeNull()
            ->and(session('impersonator'))->toBeNull();
    });

    test('stop impersonation with no impersonator clears session', function () {
        $user = User::factory()->create();

        actingAs($user)
            ->delete(route('admin.impersonation.stop'))
            ->assertRedirect(route('admin.users.index'));

        expect(session('impersonate'))->toBeNull();
    });

    test('guests cannot stop impersonation', function () {
        delete(route('admin.impersonation.stop'))
            ->assertRedirect(route('login'));
    });
});
