<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['filesystems.default' => 'local']);
    Storage::fake('local');
});

test('an uploaded icon is returned as a signed url', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    expect($user->avatar)->toContain('avatars/1/icon.webp?expiration=');
});

test('an s3 icon is signed for the browser endpoint', function (): void {
    config([
        'filesystems.default'                  => 's3',
        'filesystems.disks.s3.key'             => 'test-key',
        'filesystems.disks.s3.secret'          => 'test-secret',
        'filesystems.disks.s3.region'          => 'us-east-1',
        'filesystems.disks.s3.bucket'          => 'local',
        'filesystems.disks.s3.endpoint'        => 'http://rustfs:9000',
        'filesystems.disks.s3.public_endpoint' => 'http://localhost:9030',
        // Pinned here so the URL shape doesn't depend on the developer's AWS_USE_PATH_STYLE_ENDPOINT.
        'filesystems.disks.s3.use_path_style_endpoint' => true,
    ]);

    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();

    expect($user->avatar)->toStartWith('http://localhost:9030/local/avatars/1/icon.webp?')
        ->and($user->avatar)->toContain('X-Amz-Signature=')
        ->and($user->avatar)->not->toContain('rustfs');
});

test('the google photo is returned when nothing was uploaded', function (): void {
    $user = User::factory()->create(['avatar' => 'https://lh3.googleusercontent.com/photo']);

    expect($user->avatar)->toBe('https://lh3.googleusercontent.com/photo');
});

test('an uploaded icon wins over the google photo', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create([
        'avatar' => 'https://lh3.googleusercontent.com/photo',
    ]);

    expect($user->avatar)->toContain('avatars/1/icon.webp?expiration=')
        ->and($user->avatar)->not->toContain('googleusercontent');
});

test('the icon is null when there is neither an upload nor a google photo', function (): void {
    $user = User::factory()->create();

    expect($user->avatar)->toBeNull();
});

test('the storage path is never serialized', function (): void {
    $user = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();

    expect($user->toArray())->not->toHaveKey('avatar_path');
});
