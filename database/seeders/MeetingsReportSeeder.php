<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Actions\Reports\MeasureMeetingTime;
use App\Actions\Reports\ResolveReportWindow;
use App\Enums\ReportPeriod;
use App\Models\GoogleCalendarConnection;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Local data to try the Reports "Apps & meetings" tab (DTT-233) without a real Google account.
 *
 * Run: ./vendor/bin/sail artisan db:seed --class=MeetingsReportSeeder
 *
 * It connects three members of the first organization to a fake Google Calendar, gives them tracked time
 * on the three days before today, and warms the report's per-person cache with fake events. The cache
 * lives 15 minutes: after that the page calls the real Google with the fake tokens, gets a 401 and the
 * seeded connections are removed, so run the seeder again when the numbers disappear.
 *
 * The data sits on the three days before today, so use the "This month" period (or "Last week" when today is
 * early in the month). Expected rows (tracked / meetings / share):
 * - first member: 10h tracked, one 2h call           -> 2h 00m, 20%
 * - second member: 5h tracked, two overlapping calls -> 1h 30m, 30%
 * - third member: 2h tracked, connected, no meetings -> 0h 00m, 0%
 * - everyone else: "No calendar", left out of the totals.
 *
 * Not part of DatabaseSeeder on purpose: it fakes HTTP and only makes sense on a local environment.
 */
class MeetingsReportSeeder extends Seeder
{
    private const string EMAIL_PREFIX = 'seeded-meetings-';

    /** @var list<array{trackedSeconds: int, daysAgo: int, meetings: list<array{startHour: int, minutes: int}>}> */
    private const array MEMBERS = [
        ['trackedSeconds' => 36000, 'daysAgo' => 2, 'meetings' => [['startHour' => 13, 'minutes' => 120]]],
        ['trackedSeconds' => 18000, 'daysAgo' => 3, 'meetings' => [['startHour' => 13, 'minutes' => 60], ['startHour' => 13, 'minutes' => 90]]],
        ['trackedSeconds' => 7200, 'daysAgo' => 1, 'meetings' => []],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('This seeder fakes Google Calendar data and does not run in production.');

            return;
        }

        $organization = Organization::query()->orderBy('id')->firstOrFail();
        $ownerRoleId  = $organization->roleIdFor(DefaultOrganizationRoles::OWNER);

        /** @var User $viewer */
        $viewer = $organization->users()->wherePivot('role_id', $ownerRoleId)->firstOrFail();

        /** @var Collection<int, User> $members */
        $members = $organization->users()
            ->wherePivot('role_id', '!=', $ownerRoleId)
            ->wherePivotNull('deactivated_at')
            ->orderBy('users.id')
            ->limit(count(self::MEMBERS))
            ->get();

        if ($members->count() < count(self::MEMBERS)) {
            $this->command?->error('The first organization needs at least ' . count(self::MEMBERS) . ' active non-owner members. Run the full seeders first.');

            return;
        }

        foreach ($members->values() as $index => $member) {
            $this->connect($member);
            $this->trackTime($organization, $member, self::MEMBERS[$index]);
        }

        $this->fakeGoogle($members->values());
        $members->map(fn(User $member) => $member->id)->all()
            |> array_values(...)
            |> (fn($memberIds) => $this->warmCache($organization, $viewer, $memberIds));

        $this->command?->info(sprintf(
            'Seeded %d members of "%s". Open /%s/reports?tab=apps-meetings as %s within 15 minutes.',
            $members->count(),
            $organization->slug,
            $organization->slug,
            $viewer->email,
        ));
    }

    private function connect(User $member): void
    {
        GoogleCalendarConnection::query()->where('user_id', $member->id)->delete();

        GoogleCalendarConnection::factory()->create([
            'user_id'      => $member->id,
            'google_email' => self::EMAIL_PREFIX . $member->id . '@example.test',
            'access_token' => $this->tokenFor($member),
        ]);
    }

    /** @param array{trackedSeconds: int, daysAgo: int, meetings: list<array{startHour: int, minutes: int}>} $plan */
    private function trackTime(Organization $organization, User $member, array $plan): void
    {
        $startedAt = CarbonImmutable::now('UTC')->subDays($plan['daysAgo'])->setTime(12, 0);

        $organization->run(function () use ($member, $plan, $startedAt): void {
            $alreadySeeded = TimeEntry::query()
                ->where('user_id', $member->id)
                ->where('started_at', $startedAt)
                ->exists();

            if ($alreadySeeded) {
                return;
            }

            TimeEntry::factory()->create([
                'user_id'          => $member->id,
                'started_at'       => $startedAt,
                'ended_at'         => $startedAt->addSeconds($plan['trackedSeconds']),
                'captured_seconds' => $plan['trackedSeconds'],
                'tracked_seconds'  => $plan['trackedSeconds'],
            ]);
        });
    }

    /** @param Collection<int, User> $members */
    private function fakeGoogle(Collection $members): void
    {
        $itemsByToken = [];

        foreach ($members as $index => $member) {
            $day = CarbonImmutable::now('UTC')->subDays(self::MEMBERS[$index]['daysAgo'])->startOfDay();

            $itemsByToken[$this->tokenFor($member)] = array_map(
                fn(array $meeting, int $position) => [
                    'id'          => 'seeded-' . $member->id . '-' . $position,
                    'status'      => 'confirmed',
                    'summary'     => 'Seeded call',
                    'hangoutLink' => 'https://meet.google.com/seeded',
                    'start'       => ['dateTime' => $day->addHours($meeting['startHour'])->toIso8601ZuluString()],
                    'end'         => ['dateTime' => $day->addHours($meeting['startHour'])->addMinutes($meeting['minutes'])->toIso8601ZuluString()],
                ],
                self::MEMBERS[$index]['meetings'],
                array_keys(self::MEMBERS[$index]['meetings']),
            );
        }

        Http::fake([
            'https://www.googleapis.com/*' => fn(Request $request) => Http::response([
                'timeZone' => 'UTC',
                'items'    => $itemsByToken[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? [],
            ]),
        ]);
    }

    /**
     * Runs the real action inside the tenant (its cache is tenant scoped) once per period preset, so the
     * report page finds each person's meeting seconds already cached.
     *
     * @param list<int> $userIds
     */
    private function warmCache(Organization $organization, User $viewer, array $userIds): void
    {
        $resolveWindow = app(ResolveReportWindow::class);
        $timezone      = $viewer->resolvedTimezone();

        $organization->run(function () use ($resolveWindow, $timezone, $userIds): void {
            foreach (ReportPeriod::cases() as $period) {
                if ($period === ReportPeriod::Range) {
                    continue;
                }

                app(MeasureMeetingTime::class)->handle($userIds, $resolveWindow->handle($period, $timezone));
            }
        });
    }

    private function tokenFor(User $member): string
    {
        return 'seeded-token-' . $member->id;
    }
}
