<?php

declare(strict_types = 1);

use App\Actions\Screencasts\GenerateScreenshotThumbnail;
use App\Jobs\GenerateScreenshotThumbnailJob;
use App\Models\Organization;
use App\Models\Screenshot;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** @param array<string, mixed> $attributes */
function storedScreenshot(Organization $organization, array $attributes = []): Screenshot
{
    return $organization->run(fn(): Screenshot => Screenshot::factory()->create([
        'disk' => 'local',
        'path' => 'acme/screenshot/1-ana/capture.png',
        ...$attributes,
    ]));
}

test('a thumbnail is stored as a webp no wider than the grid needs and linked to the screenshot', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('acme/screenshot/1-ana/capture.png', UploadedFile::fake()->image('capture.png', 2880, 1800)->getContent());

    $screenshot = storedScreenshot(Organization::factory()->create());

    app(GenerateScreenshotThumbnail::class)->handle($screenshot);

    expect($screenshot->refresh()->thumbnail_path)->toBe('acme/screenshot/1-ana/thumbnails/capture.webp');

    $thumbnail = getimagesizefromstring((string) Storage::disk('local')->get('acme/screenshot/1-ana/thumbnails/capture.webp'));

    expect($thumbnail)->toMatchArray([0 => GenerateScreenshotThumbnail::WIDTH, 1 => 600, 'mime' => 'image/webp']);
});

test('a screenshot narrower than the thumbnail width keeps its own width', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('acme/screenshot/1-ana/capture.png', UploadedFile::fake()->image('capture.png', 640, 400)->getContent());

    $screenshot = storedScreenshot(Organization::factory()->create());

    app(GenerateScreenshotThumbnail::class)->handle($screenshot);

    $thumbnail = getimagesizefromstring((string) Storage::disk('local')->get((string) $screenshot->refresh()->thumbnail_path));

    expect($thumbnail)->toMatchArray([0 => 640]);
});

test('an unreadable image leaves the screenshot without a thumbnail so the original is shown instead', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('acme/screenshot/1-ana/capture.png', 'not an image');

    $screenshot = storedScreenshot(Organization::factory()->create());

    app(GenerateScreenshotThumbnail::class)->handle($screenshot);

    expect($screenshot->refresh()->thumbnail_path)->toBeNull();
    Storage::disk('local')->assertMissing('acme/screenshot/1-ana/thumbnails/capture.webp');
});

test('a thumbnail that cannot be encoded leaves the screenshot without one so the original is shown instead', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('acme/screenshot/1-ana/capture.png', UploadedFile::fake()->image('capture.png', 1, 20000)->getContent());

    $screenshot = storedScreenshot(Organization::factory()->create());

    app(GenerateScreenshotThumbnail::class)->handle($screenshot);

    expect($screenshot->refresh()->thumbnail_path)->toBeNull();
    Storage::disk('local')->assertMissing('acme/screenshot/1-ana/thumbnails/capture.webp');
});

test('the backfill command queues a thumbnail for every organization\'s stored screenshots that lack one', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();
    $missing      = storedScreenshot($organization);
    $deleted      = storedScreenshot($organization, ['deleted_at' => now()]);
    storedScreenshot($organization, ['thumbnail_path' => 'acme/screenshot/1-ana/thumbnails/done.webp']);
    storedScreenshot($organization, ['disk' => null, 'path' => null]);

    $otherOrganization = storedScreenshot(Organization::factory()->create());

    $this->artisan('screencasts:generate-thumbnails')
        ->expectsOutput('Queued 3 screencast thumbnail(s).')
        ->assertSuccessful();

    Queue::assertPushed(GenerateScreenshotThumbnailJob::class, 3);
    Queue::assertPushed(GenerateScreenshotThumbnailJob::class, fn(GenerateScreenshotThumbnailJob $job) => $job->screenshot->is($otherOrganization));
    Queue::assertPushed(GenerateScreenshotThumbnailJob::class, fn(GenerateScreenshotThumbnailJob $job) => $job->screenshot->is($missing));
    Queue::assertPushed(GenerateScreenshotThumbnailJob::class, fn(GenerateScreenshotThumbnailJob $job) => $job->screenshot->is($deleted));
});

test('a screenshot without a stored image gets no thumbnail', function (): void {
    Storage::fake('local');

    $screenshot = storedScreenshot(Organization::factory()->create(), ['disk' => null, 'path' => null]);

    app(GenerateScreenshotThumbnail::class)->handle($screenshot);

    expect($screenshot->refresh()->thumbnail_path)->toBeNull();
});
