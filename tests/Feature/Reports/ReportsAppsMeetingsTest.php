<?php

declare(strict_types = 1);

use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

use Tests\Support\AppsMeetings;

test('the apps and meetings prop is deferred and only offered on that tab', function (): void {
    ['owner' => $owner] = reportsOrganization();

    actingAs($owner)
        ->get(reportsUrl($owner->currentOrganization, ['tab' => 'apps-meetings']))
        ->assertInertia(fn(Assert $page) => $page->missing('appsMeetings')->where('tab', 'apps-meetings'));

    expect(AppsMeetings::payload($owner))->toHaveKeys(['peopleCount', 'usage', 'meetings']);
});

test('the prop is not offered on another tab', function (string $tab): void {
    ['owner' => $owner] = reportsOrganization();

    $response = actingAs($owner)->get(reportsUrl($owner->currentOrganization, ['tab' => $tab]));

    expect(collect($response->viewData('page')['deferredProps'] ?? [])->flatten()->all())->not->toContain('appsMeetings');
})->with(['overview', 'today', 'manual-time']);

test('a viewer without the reports permission gets 403', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $member = reportsMember($organization, 'Plain Member', DefaultOrganizationRoles::MEMBER);
    $member->update(['current_organization_id' => $organization->id]);

    actingAs($member)
        ->get(reportsUrl($organization, ['tab' => 'apps-meetings']))
        ->assertForbidden();
});

test('the meetings block is always available and shows zero meeting time before any call is flagged', function (): void {
    ['owner' => $owner] = reportsOrganization();

    $payload = AppsMeetings::payload($owner);

    expect($payload['usage'])->toBe(['available' => true, 'items' => []])
        ->and(array_keys($payload['meetings']))->toBe(['rows', 'total'])
        ->and(array_column($payload['meetings']['rows'], 'meetingSeconds'))->toBe([0])
        ->and($payload['meetings']['total'])->toBe(['meetingSeconds' => 0, 'trackedSeconds' => 0, 'sharePercent' => null]);
});

test('the unproductive usage lists apps and sites with their time', function (): void {
    ['owner' => $owner] = reportsOrganization();

    AppsMeetings::fakeUnproductiveUsage([
        ['key' => 'youtube', 'kind' => 'website', 'name' => 'YouTube', 'seconds' => 22800],
        ['key' => 'instagram', 'kind' => 'website', 'name' => 'Instagram', 'seconds' => 15000],
    ]);

    $usage = AppsMeetings::payload($owner)['usage'];

    expect($usage['available'])->toBeTrue()
        ->and(array_column($usage['items'], 'name'))->toBe(['YouTube', 'Instagram'])
        ->and($usage['items'][0]['seconds'])->toBe(22800);
});

test('every item is returned, largest first, so the chart can expand past five', function (): void {
    ['owner' => $owner] = reportsOrganization();

    AppsMeetings::fakeUnproductiveUsage(collect(range(1, 7))->map(fn(int $n) => [
        'key'     => "app-{$n}",
        'kind'    => 'application',
        'name'    => "App {$n}",
        'seconds' => $n * 600,
    ])->all());

    $items = AppsMeetings::payload($owner)['usage']['items'];

    expect(array_column($items, 'name'))->toBe(['App 7', 'App 6', 'App 5', 'App 4', 'App 3', 'App 2', 'App 1']);
});

test('an available source with nothing found is an empty list, not unavailable', function (): void {
    ['owner' => $owner] = reportsOrganization();

    AppsMeetings::fakeUnproductiveUsage([]);

    expect(AppsMeetings::payload($owner)['usage'])->toBe(['available' => true, 'items' => []]);
});

test('the people count follows the filters', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $dev = reportsMember($organization, 'Dev One');

    expect(AppsMeetings::payload($owner)['peopleCount'])->toBe(2)
        ->and(AppsMeetings::payload($owner, ['person' => [$dev->id]])['peopleCount'])->toBe(1);
});
