<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Local data to try the Reports "Apps & meetings" tab (DTT-233) with Meeting time (DTT-267).
 *
 * Run: ./vendor/bin/sail artisan db:seed --class=MeetingsReportSeeder
 *
 * It gives three members of the first organization tracked time on the days before today and one activity
 * sample per minute of their calls, flagged with the meeting app the desktop app would have sent.
 *
 * The data sits on the three days before today, so use the "This month" period (or "Last week" when today is
 * early in the month). Expected rows (tracked / meetings / share):
 * - first member: 10h tracked, a 2h Zoom call              -> 2h 00m, 20%
 * - second member: 5h tracked, a 1h30m Slack huddle        -> 1h 30m, 30%
 * - third member: 2h tracked, no calls                     -> 0h 00m, 0%
 * - everyone else: no tracked time, no share.
 *
 * Not part of DatabaseSeeder on purpose: it is demo data for a local environment.
 */
class MeetingsReportSeeder extends Seeder
{
    /** @var list<array{trackedSeconds: int, daysAgo: int, meetingApp: ?MeetingApp, meetingMinutes: int}> */
    private const array MEMBERS = [
        ['trackedSeconds' => 36000, 'daysAgo' => 2, 'meetingApp' => MeetingApp::Zoom, 'meetingMinutes' => 120],
        ['trackedSeconds' => 18000, 'daysAgo' => 3, 'meetingApp' => MeetingApp::SlackHuddle, 'meetingMinutes' => 90],
        ['trackedSeconds' => 7200, 'daysAgo' => 1, 'meetingApp' => null, 'meetingMinutes' => 0],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('This seeder creates demo data and does not run in production.');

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
            $this->trackTime($organization, $member, self::MEMBERS[$index]);
        }

        $this->command?->info(sprintf(
            'Seeded %d members of "%s". Open /%s/reports?tab=apps-meetings as %s.',
            $members->count(),
            $organization->slug,
            $organization->slug,
            $viewer->email,
        ));
    }

    /** @param array{trackedSeconds: int, daysAgo: int, meetingApp: ?MeetingApp, meetingMinutes: int} $plan */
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

            if ($plan['meetingApp'] === null) {
                return;
            }

            $callStartedAt = $startedAt->addHour();

            Activity::factory()
                ->count($plan['meetingMinutes'])
                ->forSession(TrackingSession::factory()->startedBy($member)->create())
                ->idle()
                ->inMeeting($plan['meetingApp'])
                ->sequence(fn(Sequence $sequence) => ['captured_at' => $callStartedAt->addMinutes($sequence->index)])
                ->create();
        });
    }
}
