<?php

declare(strict_types = 1);

use App\Enums\TrackingCommandOutcome;
use App\Enums\TrackingCommandStatus;
use App\Models\Organization;
use App\Models\TrackingCommand;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function timerCommandsUrl(Organization $organization, string $suffix = ''): string
{
    return "/api/organizations/{$organization->slug}/tracking/commands{$suffix}";
}

/** @param array<string, mixed> $attributes */
function timerCommandFor(Organization $organization, User $user, array $attributes = [], ?Closure $state = null): TrackingCommand
{
    return $organization->run(function () use ($user, $attributes, $state): TrackingCommand {
        $factory = TrackingCommand::factory()->state(['user_id' => $user->id, ...$attributes]);

        return ($state instanceof Closure ? $state($factory) : $factory)->create();
    });
}

/**
 * A desktop app session: its auth header and the id of its token.
 *
 * @return array{0: array<string, string>, 1: int}
 */
function desktopSessionFor(User $user): array
{
    app('auth')->forgetGuards();
    $token = $user->createToken('desktop');

    return [['Authorization' => 'Bearer ' . $token->plainTextToken], (int) $token->accessToken->getKey()];
}

function storedTimerCommand(TrackingCommand $command): object
{
    return DB::table('tracking_commands')->find($command->id);
}

test('the app gets its pending commands, without expired, handled or other people\'s ones', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $teammate     = activeMemberOf($organization);

    $pending = timerCommandFor($organization, $owner);
    timerCommandFor($organization, $owner, state: fn($factory) => $factory->expired());
    timerCommandFor($organization, $owner, state: fn($factory) => $factory->claimed());
    timerCommandFor($organization, $teammate);

    $this->withHeaders(tokenHeaderFor($owner))
        ->getJson(timerCommandsUrl($organization))
        ->assertOk()
        ->assertJsonCount(1, 'commands')
        ->assertJsonPath('commands.0.id', $pending->id)
        ->assertJsonPath('commands.0.action', 'start')
        ->assertJsonPath('commands.0.task_id', $pending->task_id)
        ->assertJsonPath('commands.0.status', 'pending')
        ->assertJsonPath('commands.0.expires_at', $pending->expires_at->utc()->format('Y-m-d\\TH:i:s\\Z'));
});

test('the first app to claim a command runs it and any later claim is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    [$firstApp, $firstToken] = desktopSessionFor($owner);
    [$secondApp]             = desktopSessionFor($owner);

    $this->withHeaders($firstApp)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertOk()
        ->assertJsonPath('command.status', 'claimed')
        ->assertJsonPath('command.action', 'start')
        ->assertJsonPath('command.task_id', $command->task_id);

    app('auth')->forgetGuards();

    $this->withHeaders($secondApp)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertConflict();

    expect(storedTimerCommand($command))
        ->status->toBe('claimed')
        ->claimed_by_token_id->toBe($firstToken);
});

test('the app that claimed a command can claim it again when the first answer was lost', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    [$app] = desktopSessionFor($owner);

    $this->withHeaders($app)->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))->assertOk();

    $this->travel(12)->seconds();

    $this->withHeaders($app)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertOk()
        ->assertJsonPath('command.status', 'claimed');
});

test('a claim cannot be repeated once the assistant stopped waiting for it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    [$app] = desktopSessionFor($owner);

    $this->withHeaders($app)->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))->assertOk();

    $this->travel(16)->seconds();

    $this->withHeaders($app)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertConflict();
});

test('claim and completion times keep their milliseconds', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00.800', 'UTC'));
    $command = timerCommandFor($organization, $owner, ['expires_at' => now()->addSeconds(10)]);

    [$app] = desktopSessionFor($owner);

    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00.900', 'UTC'));
    $this->withHeaders($app)->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:01.950', 'UTC'));
    $this->withHeaders($app)->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => 'started'])->assertOk();

    expect(storedTimerCommand($command))
        ->claimed_at->toBe('2026-10-07 15:00:00.900')
        ->completed_at->toBe('2026-10-07 15:00:01.950');
});

test('a browser session cannot claim or complete commands, only a desktop token', function (string $suffix): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    $this->actingAs($owner)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}{$suffix}"), ['outcome' => 'started'])
        ->assertForbidden();

    expect(storedTimerCommand($command)->status)->toBe('pending');
})->with(['claim' => '/claim', 'complete' => '/complete']);

test('a command can be claimed until its exact expiry, to the millisecond', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00.900', 'UTC'));
    $command = timerCommandFor($organization, $owner, ['expires_at' => now()->addSeconds(10)]);

    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:10.100', 'UTC'));

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertOk();

    $late = timerCommandFor($organization, $owner, ['expires_at' => now()->subMillisecond()]);

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(timerCommandsUrl($organization, "/{$late->id}/claim"))
        ->assertConflict();
});

test('an expired command cannot be claimed', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner, state: fn($factory) => $factory->expired());

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertConflict();

    expect(storedTimerCommand($command)->status)->toBe('pending');
});

test('the app reports the outcome of a command it claimed, and another app cannot', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    [$app]      = desktopSessionFor($owner);
    [$otherApp] = desktopSessionFor($owner);

    $this->withHeaders($app)->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))->assertOk();

    app('auth')->forgetGuards();

    $this->withHeaders($otherApp)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => 'started'])
        ->assertConflict();

    app('auth')->forgetGuards();

    $this->withHeaders($app)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => 'started'])
        ->assertOk()
        ->assertJsonPath('command.status', 'completed');

    expect(storedTimerCommand($command))
        ->status->toBe(TrackingCommandStatus::Completed->value)
        ->outcome->toBe(TrackingCommandOutcome::Started->value);
});

test('an outcome is refused for a command that was not claimed or is already completed', function (Closure $state): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner, state: $state);

    $this->withHeaders(tokenHeaderFor($owner))
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => 'started'])
        ->assertConflict();
})->with([
    'pending'   => [fn($factory) => $factory],
    'completed' => [fn($factory) => $factory->completed()],
]);

test('an unknown outcome is refused', function (): void {
    $owner         = User::factory()->withOrganization()->create();
    $organization  = $owner->currentOrganization;
    [$app, $token] = desktopSessionFor($owner);
    $command       = timerCommandFor($organization, $owner, ['claimed_by_token_id' => $token], fn($factory) => $factory->claimed());

    $this->withHeaders($app)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => 'stopped'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('outcome');
});

test('an outcome that does not answer the command\'s action is refused', function (string $action, string $outcome): void {
    $owner         = User::factory()->withOrganization()->create();
    $organization  = $owner->currentOrganization;
    [$app, $token] = desktopSessionFor($owner);
    $command       = timerCommandFor($organization, $owner, ['claimed_by_token_id' => $token], fn($factory) => $action === 'pause' ? $factory->pause()->claimed() : $factory->claimed());

    $this->withHeaders($app)
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/complete"), ['outcome' => $outcome])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('outcome');

    expect(storedTimerCommand($command)->status)->toBe('claimed');
})->with([
    'pause answered as started'      => ['pause', 'started'],
    'pause answered as unknown task' => ['pause', 'unknown_task'],
    'start answered as paused'       => ['start', 'paused'],
    'start answered as not paused'   => ['start', 'already_paused'],
]);

test('a member cannot claim or complete a teammate\'s command', function (string $suffix): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $teammate     = activeMemberOf($organization);
    $command      = timerCommandFor($organization, $owner);

    $this->withHeaders(tokenHeaderFor($teammate))
        ->postJson(timerCommandsUrl($organization, "/{$command->id}{$suffix}"), ['outcome' => 'started'])
        ->assertNotFound();

    expect(storedTimerCommand($command)->status)->toBe('pending');
})->with(['claim' => '/claim', 'complete' => '/complete']);

test('an outsider or a deactivated member is forbidden', function (string $suffix): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $outsider     = User::factory()->create();
    $command      = timerCommandFor($organization, $member);
    $send         = fn(User $user) => $suffix === ''
        ? $this->withHeaders(tokenHeaderFor($user))->getJson(timerCommandsUrl($organization))
        : $this->withHeaders(tokenHeaderFor($user))->postJson(timerCommandsUrl($organization, "/{$command->id}{$suffix}"), ['outcome' => 'started']);

    $send($outsider)->assertForbidden();

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $send($member)->assertForbidden();

    expect(storedTimerCommand($command)->status)->toBe('pending');
})->with(['list' => '', 'claim' => '/claim', 'complete' => '/complete']);

test('an unauthenticated request is refused', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $this->getJson(timerCommandsUrl($organization))->assertUnauthorized();
});

test('an mcp token cannot use the desktop command endpoints', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $command      = timerCommandFor($organization, $owner);

    $this->withHeaders(['Authorization' => 'Bearer ' . mcpTokenFor($owner, $organization)])
        ->postJson(timerCommandsUrl($organization, "/{$command->id}/claim"))
        ->assertForbidden();
});
