<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('parses worklog rows from data[0] keeping names exactly', function (): void {
    Http::fake(['td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[
        ['start' => '2026-03-04T09:00:00', 'time' => 1800, 'mode' => 'computer', 'userId' => 'u1', 'taskId' => 't1', 'projectId' => 'p1', 'taskName' => '[Dev] Login page', 'projectName' => ' Marketing Site ', 'reason' => null],
        ['start' => '2026-03-04T10:00:00+01:00', 'mode' => 'manual', 'userId' => 'u1', 'reason' => 'Meeting'],
    ]]])]);

    $entries = TimeDoctor::worklogs()->list('tok', 'c1', 'u1', CarbonImmutable::parse('2026-03-04T00:00:00+01:00'), CarbonImmutable::parse('2026-03-05T00:00:00Z'));

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->start->toIso8601ZuluString())->toBe('2026-03-04T09:00:00Z')
        ->and($entries[0]->time)->toBe(1800)
        ->and($entries[0]->mode)->toBe('computer')
        ->and($entries[0]->taskName)->toBe('[Dev] Login page')
        ->and($entries[0]->projectName)->toBe(' Marketing Site ')
        ->and($entries[0]->isRunning())->toBeFalse()
        ->and($entries[1]->start->toIso8601ZuluString())->toBe('2026-03-04T09:00:00Z')
        ->and($entries[1]->taskId)->toBeNull()
        ->and($entries[1]->reason)->toBe('Meeting')
        ->and($entries[1]->isRunning())->toBeTrue();

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $r) => $r['task-project-names'] === 'true'
        && $r['user'] === 'u1'
        && $r['company'] === 'c1'
        && $r['from'] === '2026-03-03T23:00:00Z'
        && $r['to'] === '2026-03-05T00:00:00Z');
});

it('treats zero time as running and an empty worklog as empty', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [[['start' => '2026-03-04T09:00:00Z', 'time' => 0, 'mode' => 'computer', 'userId' => 'u1']]]])
        ->push(['data' => []])]);

    $from = CarbonImmutable::parse('2026-03-04');

    expect(TimeDoctor::worklogs()->list('tok', 'c1', 'u1', $from, $from)[0]->isRunning())->toBeTrue()
        ->and(TimeDoctor::worklogs()->list('tok', 'c1', 'u1', $from, $from))->toBeEmpty();
});

it('refuses a worklog row it cannot place in time', function (array $row, string $message): void {
    Http::fake(['td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[['time' => 1800, 'userId' => 'u1', ...$row]]]])]);

    $from = CarbonImmutable::parse('2026-03-04');

    expect(fn() => TimeDoctor::worklogs()->list('tok', 'c1', 'u1', $from, $from))->toThrow(TimeDoctorException::class, $message);
})->with([
    'no start'         => [[], 'Time Doctor returned an unexpected response.'],
    'unreadable start' => [['start' => 'yesterdayish'], 'Time Doctor returned an unreadable date.'],
]);
