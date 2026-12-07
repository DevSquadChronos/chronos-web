<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use App\Models\TrackingCommand;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test("another organization's timer command is never listed, claimed or completed", function (): void {
    $user          = User::factory()->withOrganization()->create();
    $organizationA = $user->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    $organizationB->users()->attach($user, ['role_id' => $organizationB->roleIdFor('member')]);

    $commandInB = $organizationB->run(fn() => TrackingCommand::factory()->create(['user_id' => $user->id]));
    $headers    = tokenHeaderFor($user);
    $base       = "/api/organizations/{$organizationA->slug}/tracking/commands";

    $this->withHeaders($headers)->getJson($base)->assertOk()->assertJsonCount(0, 'commands');
    $this->withHeaders($headers)->postJson("{$base}/{$commandInB->id}/claim")->assertNotFound();
    $this->withHeaders($headers)->postJson("{$base}/{$commandInB->id}/complete", ['outcome' => 'started'])->assertNotFound();

    expect(DB::table('tracking_commands')->where('id', $commandInB->id)->value('status'))->toBe('pending');
});

test('an mcp token of one organization cannot start or edit time in another', function (): void {
    $user          = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organizationA = $user->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    $organizationB->users()->attach($user, ['role_id' => $organizationB->roleIdFor('owner')]);

    $taskInB  = taskReachableBy($organizationB, $user);
    $entryInB = $organizationB->run(fn() => TimeEntry::factory()->create(['user_id' => $user->id, 'started_at' => now()->subHours(2), 'ended_at' => now()->subHour()]));
    $token    = mcpTokenFor($user, $organizationA);

    $start = mcpRequest($organizationA, $token, 'tools/call', ['name' => 'start-timer', 'arguments' => ['task_id' => $taskInB]])->json('result');
    $edit  = mcpRequest($organizationA, $token, 'tools/call', ['name' => 'edit-time-entry', 'arguments' => [
        'entry_id'   => $entryInB->id,
        'started_at' => now()->subHours(3)->toIso8601String(),
        'ended_at'   => now()->subHour()->toIso8601String(),
        'reason'     => 'Forgot to start',
        'version'    => $entryInB->updated_at?->toIso8601ZuluString('millisecond'),
    ]])->json('result');

    expect($start['isError'])->toBeTrue()
        ->and($start['content'][0]['text'])->toContain('No task with this id')
        ->and($edit['isError'])->toBeTrue()
        ->and($edit['content'][0]['text'])->toContain('No entry with this id')
        ->and(DB::table('tracking_commands')->count())->toBe(0);

    mcpRequest($organizationB, $token, 'tools/list')->assertForbidden();
});
