<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Database\Seeders\ActivityBaselineSeeder;

use function Pest\Laravel\seed;

use Tests\Support\ActivityBaselineReport;

/** @return array<string, array<string, mixed>> rows of this week keyed by name */
function seededBaselineRows(User $owner): array
{
    return collect(ActivityBaselineReport::rows($owner, ['period' => 'this-week']))->keyBy('name')->all();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 18:00:00', 'UTC'));
    $this->owner = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['email' => 'dev@devsquad.com']);
});

test('the seeder covers every Activity baseline scenario of the task', function () {
    seed(ActivityBaselineSeeder::class);

    $rows = seededBaselineRows($this->owner);

    expect(array_slice(array_keys($rows), 0, 3))->toBe(['Gabriel Lima', 'Mia Lee', 'Diego Alves'])
        ->and(ActivityBaselineReport::periods($rows['Mia Lee']))->toBe([
            ['date' => '2026-11-03', 'start' => '09:00', 'end' => '10:00', 'activity' => 30],
            ['date' => '2026-11-03', 'start' => '13:10', 'end' => '14:50', 'activity' => 35],
            ['date' => '2026-11-04', 'start' => '11:40', 'end' => '11:50', 'activity' => 20],
        ])
        ->and($rows['Mia Lee']['timezone'])->toBe('America/Sao_Paulo')
        ->and($rows['Gabriel Lima']['usual'])->toBe(70)
        ->and($rows['Gabriel Lima']['vsUsual'])->toBe(-10)
        ->and($rows['Carla Dias']['vsUsual'])->toBe(-8)
        ->and($rows['Carla Dias']['flaggedPeriods'])->toBe([])
        ->and($rows['Bruno Costa']['vsUsual'])->toBe(1)
        ->and($rows['Bruno Costa']['flaggedPeriods'])->toBe([])
        ->and(array_column($rows['Diego Alves']['flaggedPeriods'], 'direction'))->toBe(['above'])
        ->and($rows['Diego Alves']['vsUsual'])->toBeGreaterThan(3)
        ->and($rows['Eva Rocha']['usual'])->toBeNull()
        ->and($rows['Eva Rocha']['flaggedPeriods'])->toBe([])
        ->and($rows['Helena Martins']['usual'])->toBe(70)
        ->and($rows['Helena Martins']['activity'])->toBeNull();
});

test('running the seeder again replaces its data instead of adding to it', function () {
    seed(ActivityBaselineSeeder::class);
    seed(ActivityBaselineSeeder::class);

    $rows = seededBaselineRows($this->owner);

    expect($rows['Mia Lee']['flaggedPeriods'])->toHaveCount(3)
        ->and($rows['Bruno Costa']['vsUsual'])->toBe(1)
        ->and(User::query()->where('email', 'like', 'baseline.%@example.com')->count())->toBe(7);
});

test('the seeded minutes have different keyboard and mouse shares, the higher one being the scenario value', function () {
    seed(ActivityBaselineSeeder::class);

    $bruno   = User::query()->where('email', 'baseline.bruno@example.com')->sole();
    $minutes = Illuminate\Support\Facades\DB::table('activities')
        ->join('tracking_sessions', 'tracking_sessions.id', '=', 'activities.tracking_session_id')
        ->where('tracking_sessions.user_id', $bruno->id)
        ->where('activities.captured_at', '>=', '2026-11-02 00:00:00')
        ->get(['keyboard_activity_percent as keyboard', 'mouse_activity_percent as mouse']);

    expect($minutes)->not->toBeEmpty()
        ->and($minutes->every(fn(object $minute) => max($minute->keyboard, $minute->mouse) === 71))->toBeTrue()
        ->and($minutes->contains(fn(object $minute) => $minute->keyboard !== $minute->mouse))->toBeTrue();
});
