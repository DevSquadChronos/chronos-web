<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
});

test('signing in with google does not replace an uploaded icon', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create([
        'google_id' => 'google-123',
        'email'     => 'maria@example.com',
        'avatar'    => 'https://lh3.googleusercontent.com/a/old-photo',
    ]);

    mockGoogleUser('google-123', 'maria@example.com', 'Maria', avatar: 'https://lh3.googleusercontent.com/a/new-photo');

    $this->get(route('auth.google.callback'));

    $user->refresh();

    expect($user->avatar)->toContain('avatars/1/icon.webp')
        ->and($user->avatar)->not->toContain('googleusercontent')
        ->and($user->getRawOriginal('avatar'))->toBe('https://lh3.googleusercontent.com/a/new-photo');
});

test('removing the icon brings the google photo back', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create([
        'avatar' => 'https://lh3.googleusercontent.com/a/photo',
    ]);
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($user)->delete(route('profile.avatar.destroy'));

    expect($user->fresh()->avatar)->toBe('https://lh3.googleusercontent.com/a/photo');
});

test('removing the icon of a user without a google photo leaves no icon', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($user)->delete(route('profile.avatar.destroy'));

    expect($user->fresh()->avatar)->toBeNull();
});

test('deleting the account deletes the icon file', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    expect($user->fresh())->toBeNull();

    Storage::disk('local')->assertMissing('avatars/1/icon.webp');
});

test('the profile page tells whether an icon was uploaded', function (): void {
    $withIcon    = User::factory()->withUploadedAvatar()->create();
    $withoutIcon = User::factory()->create();

    actingAs($withIcon)
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('hasUploadedAvatar', true));

    actingAs($withoutIcon)
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('hasUploadedAvatar', false));
});

test('a stored icon that cannot be deleted is logged and the icon is still removed', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create(['avatar' => null]);
    Log::spy();
    Storage::shouldReceive('disk->delete')->with('avatars/1/icon.webp')->andReturnFalse();

    actingAs($user)->delete(route('profile.avatar.destroy'));

    expect($user->fresh()->avatar_path)->toBeNull();
    Log::shouldHaveReceived('error')->with('Could not delete a profile icon file.', ['user_id' => $user->id, 'path' => 'avatars/1/icon.webp'])->once();
});
