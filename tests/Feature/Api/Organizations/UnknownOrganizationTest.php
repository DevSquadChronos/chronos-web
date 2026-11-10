<?php

declare(strict_types = 1);

use App\Models\Organization;

test('an unknown organization slug is a plain 404 that echoes nothing back', function (string $method, string $path): void {
    config(['app.debug' => false]);

    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->json($method, "/api/organizations/no-such-organization/{$path}");

    $response->assertNotFound();
    $response->assertExactJson(['message' => '']);
    expect($response->getContent())->not->toContain('no-such-organization')->not->toContain('Organization');
})->with([
    'tasks'               => ['GET', 'tasks'],
    'time summary'        => ['GET', 'time-summary'],
    'time entries'        => ['GET', 'time-entries'],
    'add time entry'      => ['POST', 'time-entries'],
    'edit time entry'     => ['PUT', 'time-entries/1'],
    'monitoring settings' => ['GET', 'monitoring-settings'],
    'active session'      => ['GET', 'tracking/sessions/active'],
    'session upsert'      => ['POST', 'tracking/sessions'],
    'time report'         => ['PATCH', 'tracking/sessions/' . 'a-session/time'],
    'activity'            => ['POST', 'tracking/sessions/' . 'a-session/activity'],
    'screenshots'         => ['POST', 'tracking/sessions/' . 'a-session/screenshots'],
]);
