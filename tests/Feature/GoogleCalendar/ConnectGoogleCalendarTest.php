<?php

declare(strict_types = 1);

use App\Actions\GoogleCalendar\ConnectGoogleCalendar;
use App\Models\GoogleCalendarConnection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config()->set('services.google.calendar_redirect', 'https://chronos.test/integrations/google-calendar/callback');
});

/** @return array{organization: string, user_id: int} */
function googleCalendarOAuthSession(Organization $organization, User $user): array
{
    return ['organization' => $organization->slug, 'user_id' => $user->id];
}

function googleCalendarCallbackUrl(array $query = ['code' => 'the-code', 'state' => 'the-state']): string
{
    return route('integrations.google-calendar.oauth.callback', $query);
}

function mockGoogleCalendarRedirect(string $target): void
{
    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('redirectUrl')->with('https://chronos.test/integrations/google-calendar/callback')->andReturnSelf();
    Socialite::shouldReceive('scopes')->with([ConnectGoogleCalendar::CALENDAR_SCOPE])->andReturnSelf();
    Socialite::shouldReceive('with')->with(['access_type' => 'offline', 'prompt' => 'consent select_account'])->andReturnSelf();
    Socialite::shouldReceive('redirect')->andReturn(new RedirectResponse($target));
}

test('a member starts the google consent for their own account', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $member       = activeMemberOf($organization);

    mockGoogleCalendarRedirect('https://accounts.google.com/o/oauth2/auth?state=abc');

    actingAs($member)
        ->withHeaders(['X-Inertia' => 'true'])
        ->post(route('integrations.google-calendar.connect', ['organization' => $organization->slug]))
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://accounts.google.com/o/oauth2/auth?state=abc')
        ->assertSessionHas('google_calendar_oauth', ['organization' => $organization->slug, 'user_id' => $member->id]);
});

test('the callback stores the connection with encrypted tokens', function (): void {
    $this->freezeSecond();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mockGoogleCalendarConsent('ana@example.com', ['openid', 'email', ConnectGoogleCalendar::CALENDAR_SCOPE], expiresIn: 3599);

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl())
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Google Calendar connected'])
        ->assertSessionMissing('google_calendar_oauth');

    $connection = $owner->googleCalendarConnection()->sole();

    expect($connection->google_email)->toBe('ana@example.com')
        ->and($connection->access_token)->toBe('access-token')
        ->and($connection->refresh_token)->toBe('refresh-token')
        ->and($connection->token_expires_at->timestamp)->toBe(now()->addSeconds(3599)->timestamp)
        ->and(DB::table('google_calendar_connections')->value('access_token'))->not->toBe('access-token')
        ->and(DB::table('google_calendar_connections')->value('refresh_token'))->not->toBe('refresh-token');
});

test('the callback refuses the connection and explains why', function (array $approvedScopes, ?string $refreshToken, string $message): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mockGoogleCalendarConsent('ana@example.com', $approvedScopes, $refreshToken);

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl())
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => $message])
        ->assertSessionMissing('google_calendar_oauth');

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
})->with([
    'calendar access unticked' => [['openid', 'email'], 'refresh-token', 'Chronos needs access to your calendar. Connect again and allow calendar access.'],
    'no refresh token'         => [[ConnectGoogleCalendar::CALENDAR_SCOPE], null, 'Google Calendar was not connected. Please try again.'],
]);

test('the callback keeps nothing when the user cancels the consent', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Socialite::shouldReceive('driver')->never();

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl(['error' => 'access_denied', 'state' => 'the-state']))
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Google Calendar was not connected.'])
        ->assertSessionMissing('google_calendar_oauth');

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
});

test('the callback refuses a consent the signed in user did not start', function (bool $startedByAnotherUser): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $session      = $startedByAnotherUser ? ['google_calendar_oauth' => googleCalendarOAuthSession($organization, User::factory()->create())] : [];

    Socialite::shouldReceive('driver')->never();

    actingAs($owner)
        ->withSession($session)
        ->get(googleCalendarCallbackUrl())
        ->assertRedirect(route('home'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Google Calendar was not connected. Please try again.'])
        ->assertSessionMissing('google_calendar_oauth');

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
})->with(['no pending consent' => false, 'consent started by another user' => true]);

test('the callback reports a failed code exchange', function (): void {
    Exceptions::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('redirectUrl')->andReturnSelf();
    Socialite::shouldReceive('user')->andThrow(new InvalidStateException());

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl())
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Google Calendar was not connected. Please try again.'])
        ->assertSessionMissing('google_calendar_oauth');

    Exceptions::assertReported(InvalidStateException::class);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
});

test('connecting again with another account replaces the single connection', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    GoogleCalendarConnection::factory()->for($owner)->create(['google_email' => 'old@example.com']);

    mockGoogleCalendarConsent('new@example.com', [ConnectGoogleCalendar::CALENDAR_SCOPE], 'new-refresh', 'new-access');

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl())
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]));

    $connection = GoogleCalendarConnection::query()->sole();

    expect($connection->user_id)->toBe($owner->id)
        ->and($connection->google_email)->toBe('new@example.com')
        ->and($connection->access_token)->toBe('new-access')
        ->and($connection->refresh_token)->toBe('new-refresh');
});

test('connect is throttled after ten attempts a minute', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $connectUrl   = route('integrations.google-calendar.connect', ['organization' => $organization->slug]);

    mockGoogleCalendarRedirect('https://accounts.google.com/o/oauth2/auth');

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        actingAs($owner)->withHeaders(['X-Inertia' => 'true'])->post($connectUrl)->assertStatus(409);
    }

    actingAs($owner)->withHeaders(['X-Inertia' => 'true'])->post($connectUrl)->assertTooManyRequests();
});

test('the callback refuses an account google returns without oauth tokens', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('redirectUrl')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn(Mockery::mock(SocialiteUserContract::class));

    actingAs($owner)
        ->withSession(['google_calendar_oauth' => googleCalendarOAuthSession($organization, $owner)])
        ->get(googleCalendarCallbackUrl())
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Google Calendar was not connected. Please try again.']);

    expect(GoogleCalendarConnection::query()->count())->toBe(0);
});
