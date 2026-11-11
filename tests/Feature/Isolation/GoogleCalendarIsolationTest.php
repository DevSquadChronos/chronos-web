<?php

declare(strict_types = 1);

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config()->set('inertia.ssr.enabled', false);
});

function isolationCalendarEventsUrl(): string
{
    return route('api.calendar.events.index', ['from' => '2026-11-05T03:00:00.000Z', 'to' => '2026-11-07T03:00:00.000Z']);
}

test("a user never reads another user's calendar", function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $ana          = activeMemberOf($organization);
    $bob          = activeMemberOf($organization);

    GoogleCalendarConnection::factory()->for($ana)->create(['google_email' => 'ana@example.com', 'access_token' => 'ana-access']);

    getJson(isolationCalendarEventsUrl(), tokenHeaderFor($bob))
        ->assertOk()
        ->assertExactJson(['connected' => false, 'account' => null, 'events' => []]);

    Http::assertNothingSent();

    GoogleCalendarConnection::factory()->for($bob)->create(['google_email' => 'bob@example.com', 'access_token' => 'bob-access']);

    Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['timeZone' => 'UTC', 'items' => []])]);

    getJson(isolationCalendarEventsUrl(), tokenHeaderFor($bob))
        ->assertOk()
        ->assertJson(['connected' => true, 'account' => 'bob@example.com']);

    Http::assertSent(fn(Request $request) => $request->hasHeader('Authorization', 'Bearer bob-access'));
    Http::assertNotSent(fn(Request $request) => $request->hasHeader('Authorization', 'Bearer ana-access'));
});

test("a member of the same organization does not see another member's google account", function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $ana          = activeMemberOf($organization);
    $bob          = activeMemberOf($organization);

    GoogleCalendarConnection::factory()->for($ana)->create();

    actingAs($bob)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('googleCalendar', null));
});

test('one connection is shared by every organization of the user and survives leaving one', function (): void {
    $user              = User::factory()->withOrganization()->create();
    $firstOrganization = $user->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $otherOrganization->users()->attach($user, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    GoogleCalendarConnection::factory()->for($user)->create(['google_email' => 'ana@example.com']);

    foreach ([$firstOrganization, $otherOrganization] as $organization) {
        actingAs($user)
            ->get(route('integrations.index', ['organization' => $organization->slug]))
            ->assertInertia(fn(Assert $page) => $page->where('googleCalendar', ['email' => 'ana@example.com']));
    }

    $otherOrganization->users()->detach($user);

    expect($user->googleCalendarConnection()->exists())->toBeTrue();
});

test("disconnecting only ever removes the signed in user's connection", function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $ana          = activeMemberOf($organization);
    $bob          = activeMemberOf($organization);

    GoogleCalendarConnection::factory()->for($ana)->create(['refresh_token' => 'ana-refresh']);

    actingAs($bob)
        ->delete(route('integrations.google-calendar.destroy', ['organization' => $organization->slug]))
        ->assertRedirect();

    Http::assertNothingSent();

    expect($ana->googleCalendarConnection()->exists())->toBeTrue();
});

test('disconnecting from one organization removes the connection shown in the other', function (): void {
    $user              = User::factory()->withOrganization()->create();
    $firstOrganization = $user->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $otherOrganization->users()->attach($user, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    GoogleCalendarConnection::factory()->for($user)->create();

    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);

    actingAs($user)->delete(route('integrations.google-calendar.destroy', ['organization' => $otherOrganization->slug]));

    actingAs($user->fresh())
        ->get(route('integrations.index', ['organization' => $firstOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('googleCalendar', null));
});
