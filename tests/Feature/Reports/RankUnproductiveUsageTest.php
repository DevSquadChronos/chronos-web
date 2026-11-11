<?php

declare(strict_types = 1);

use App\Actions\Reports\RankUnproductiveUsage;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\AppUsage;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;

/** @return array<int, array{key: string, kind: string, name: string, seconds: int}>|null
 * @throws Exception
 */
function rankUnproductive(User $viewer, array $userIds): ?array
{
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Past30Days, '2026-10-01', '2026-10-29', 'UTC');

    return $viewer->currentOrganization->run(fn() => app(RankUnproductiveUsage::class)->handle($userIds, $window));
}

function recordUsage(Organization $organization, User $user, string $kind, string $identifier, int $seconds, string $capturedAt = '2026-10-20 10:00:00'): void
{
    $organization->run(function () use ($user, $kind, $identifier, $seconds, $capturedAt): void {
        $session = TrackingSession::factory()->create(['user_id' => $user->id]);

        AppUsage::factory()->forSession($session)->{$kind}($identifier)->at(CarbonImmutable::parse($capturedAt, 'UTC'))->create(['seconds' => $seconds]);
    });
}

test('only unproductive apps and sites are ranked, biggest first', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    recordUsage($organization, $owner, 'website', 'youtube.com', 600);
    recordUsage($organization, $owner, 'application', 'Spotify', 300);
    recordUsage($organization, $owner, 'website', 'github.com', 900);
    recordUsage($organization, $owner, 'application', 'Unknown Tool', 900);

    expect(rankUnproductive($owner, [$owner->id]))->toBe([
        ['key' => 'website:youtube.com', 'kind' => 'website', 'name' => 'youtube.com', 'seconds' => 600],
        ['key' => 'application:spotify', 'kind' => 'application', 'name' => 'Spotify', 'seconds' => 300],
    ]);
});

test('spellings of the same app or site are merged', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    recordUsage($organization, $owner, 'website', 'youtube.com', 100);
    recordUsage($organization, $owner, 'website', 'https://www.YouTube.com/watch', 200, '2026-10-20 11:00:00');
    recordUsage($organization, $owner, 'application', 'Spotify', 50);
    recordUsage($organization, $owner, 'application', 'spotify', 25, '2026-10-20 11:00:00');

    $items = rankUnproductive($owner, [$owner->id]);

    expect($items)->toHaveCount(2)
        ->and(array_column($items, 'seconds', 'key'))->toBe(['website:youtube.com' => 300, 'application:spotify' => 75]);
});

test('only the five biggest entries are returned', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    foreach (['facebook', 'instagram', 'tiktok', 'snapchat', 'whatsapp', 'telegram'] as $index => $app) {
        recordUsage($organization, $owner, 'application', $app, 100 + $index);
    }

    $items = rankUnproductive($owner, [$owner->id]);

    expect($items)->toHaveCount(5)
        ->and($items[0]['name'])->toBe('telegram')
        ->and(array_column($items, 'name'))->not->toContain('facebook');
});

test('usage outside the window or from other people is left out', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $colleague                                           = reportsMember($organization, 'Casey Colleague');

    recordUsage($organization, $owner, 'website', 'youtube.com', 100);
    recordUsage($organization, $owner, 'website', 'youtube.com', 999, '2026-09-30 23:59:59');
    recordUsage($organization, $owner, 'website', 'youtube.com', 999, '2026-10-30 00:00:00');
    recordUsage($organization, $colleague, 'website', 'youtube.com', 777);

    expect(rankUnproductive($owner, [$owner->id]))->toBe([
        ['key' => 'website:youtube.com', 'kind' => 'website', 'name' => 'youtube.com', 'seconds' => 100],
    ]);
});

test('usage from another organization never counts', function (): void {
    ['owner' => $owner] = reportsOrganization();
    $outsider           = User::factory()->withOrganization()->create();

    recordUsage($outsider->currentOrganization, $outsider, 'website', 'youtube.com', 500);

    expect(rankUnproductive($owner, [$owner->id, $outsider->id]))->toBe([]);
});

test('no people or no usage is available but empty', function (): void {
    ['owner' => $owner] = reportsOrganization();

    expect(rankUnproductive($owner, []))->toBe([])
        ->and(rankUnproductive($owner, [$owner->id]))->toBe([]);
});
