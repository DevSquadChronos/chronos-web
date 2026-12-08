<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
});

/**
 * A fake upload reports its type from the file name, so only a real file proves
 * that validation looks at the content.
 */
function realFileNamedAsPng(string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'avatar');
    file_put_contents($path, $content);

    return new UploadedFile($path, 'icon.png', 'image/png', null, true);
}

test('a valid image becomes the profile icon', function (string $fileName): void {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image($fileName, 200, 200)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Profile icon updated.');

    $user->refresh();

    expect($user->avatar_path)->toStartWith('avatars/' . $user->id . '/')
        ->and($user->avatar)->toContain($user->avatar_path);

    Storage::disk('local')->assertExists($user->avatar_path);
})->with(['icon.png', 'icon.jpg', 'icon.webp']);

test('replacing the icon deletes the previous file', function (): void {
    $user = User::factory()->create();

    actingAs($user)->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image('first.png')]);
    $firstPath = $user->fresh()->avatar_path;

    actingAs($user)->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image('second.png')]);
    $secondPath = $user->fresh()->avatar_path;

    expect($secondPath)->not->toBe($firstPath);

    Storage::disk('local')->assertMissing($firstPath);
    Storage::disk('local')->assertExists($secondPath);
});

test('removing the icon clears it and deletes the file', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($user)
        ->delete(route('profile.avatar.destroy'))
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Profile icon removed.');

    expect($user->fresh()->avatar_path)->toBeNull();

    Storage::disk('local')->assertMissing('avatars/1/icon.webp');
});

test('removing when there is no icon changes nothing', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->delete(route('profile.avatar.destroy'))
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->avatar_path)->toBeNull();
});

test('a refused upload leaves the current icon and file untouched', function (UploadedFile $file): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($user)
        ->from(route('profile.edit'))
        ->post(route('profile.avatar.update'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->avatar_path)->toBe('avatars/1/icon.webp');

    Storage::disk('local')->assertExists('avatars/1/icon.webp');
})->with([
    'a gif'               => fn() => UploadedFile::fake()->image('icon.gif'),
    'an svg'              => fn() => UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    'a file over 5 MB'    => fn() => UploadedFile::fake()->image('icon.png')->size(5121),
    'text renamed to png' => fn() => realFileNamedAsPng('not-an-image'),
    'a pdf'               => fn() => UploadedFile::fake()->create('icon.pdf', 10, 'application/pdf'),
]);

test('an upload without a file is refused', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->from(route('profile.edit'))
        ->post(route('profile.avatar.update'), [])
        ->assertSessionHasErrors('avatar');
});

test('guests cannot upload or remove an icon', function (): void {
    $this->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image('icon.png')])
        ->assertRedirect(route('login'));

    $this->delete(route('profile.avatar.destroy'))
        ->assertRedirect(route('login'));
});

test('the icon endpoints are throttled', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 10) as $attempt) {
        actingAs($user)->delete(route('profile.avatar.destroy'))->assertRedirect(route('profile.edit'));
    }

    actingAs($user)->delete(route('profile.avatar.destroy'))->assertTooManyRequests();
});

test('a user can only change their own icon', function (): void {
    $other = User::factory()->withUploadedAvatar('avatars/2/icon.webp')->create();
    $user  = User::factory()->create();

    actingAs($user)->post(route('profile.avatar.update'), ['avatar' => UploadedFile::fake()->image('icon.png')]);

    expect($other->fresh()->avatar_path)->toBe('avatars/2/icon.webp')
        ->and($user->fresh()->avatar_path)->not->toBeNull();
});
