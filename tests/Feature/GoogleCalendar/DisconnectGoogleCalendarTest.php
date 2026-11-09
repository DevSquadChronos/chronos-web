<?php

declare(strict_types = 1);

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function googleCalendarDestroyUrl(User $user): string
{
    return route('integrations.google-calendar.destroy', ['organization' => $user->currentOrganization->slug]);
}

test('disconnecting revokes the grant at google and deletes the connection', function (): void {
    $owner = User::factory()->withOrganization()->create();

    GoogleCalendarConnection::factory()->for($owner)->create(['refresh_token' => 'the-refresh']);

    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);

    actingAs($owner)
        ->delete(googleCalendarDestroyUrl($owner))
        ->assertRedirect(route('integrations.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Google Calendar disconnected']);

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://oauth2.googleapis.com/revoke'
        && $request->isForm()
        && $request->data() === ['token' => 'the-refresh']);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
});

test('disconnecting still deletes the connection when google cannot revoke', function (Closure $failingRevokeResponse): void {
    Log::spy();

    $owner = User::factory()->withOrganization()->create();

    GoogleCalendarConnection::factory()->for($owner)->create();

    Http::fake(['https://oauth2.googleapis.com/revoke' => $failingRevokeResponse]);

    actingAs($owner)
        ->delete(googleCalendarDestroyUrl($owner))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Google Calendar disconnected']);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);

    Log::shouldHaveReceived('warning')->withArgs(fn(string $message, array $context) => $message === 'Google request failed'
        && $context['url'] === 'https://oauth2.googleapis.com/revoke')->once();
})->with([
    'google error'     => fn() => fn() => Http::response(['error' => 'server'], 500),
    'connection error' => fn() => fn() => throw new ConnectionException('Connection timed out'),
]);

test('disconnecting without a connection does nothing', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->delete(googleCalendarDestroyUrl($owner))
        ->assertRedirect(route('integrations.index', ['organization' => $owner->currentOrganization->slug]));

    Http::assertNothingSent();
});

test('after disconnecting the tracker gets no events', function (): void {
    $owner = User::factory()->withOrganization()->create();

    GoogleCalendarConnection::factory()->for($owner)->create();

    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);

    actingAs($owner)->delete(googleCalendarDestroyUrl($owner));

    getJson(route('api.calendar.events.index', ['from' => '2026-11-05T03:00:00.000Z', 'to' => '2026-11-07T03:00:00.000Z']), tokenHeaderFor($owner))
        ->assertOk()
        ->assertExactJson(['connected' => false, 'account' => null, 'events' => []]);
});

test('disconnect is throttled after ten attempts a minute', function (): void {
    $owner = User::factory()->withOrganization()->create();

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        actingAs($owner)->delete(googleCalendarDestroyUrl($owner))->assertRedirect();
    }

    actingAs($owner)->delete(googleCalendarDestroyUrl($owner))->assertTooManyRequests();
});
