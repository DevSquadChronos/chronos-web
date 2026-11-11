<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\UsageKind;
use App\Models\AppUsage;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Local data for the whole Reports "Apps & meetings" tab (DTT-233): the "Unproductive apps & sites" chart
 * and the "Time in meetings" table.
 *
 * Run: ./vendor/bin/sail artisan db:seed --class=AppsMeetingsReportSeeder
 *
 * Meetings come from MeetingsReportSeeder (fake Google Calendar, cache warm for 15 minutes, so run this
 * seeder again when the meeting numbers disappear). This seeder adds the app and site usage samples for
 * the same three members, on the same three days before today, so use the "This month" period (or
 * "Last week" when today is early in the month).
 *
 * Expected ranking for the unproductive chart (only unproductive entries count, spellings are merged):
 * - instagram.com 2h 30m, youtube.com 2h 00m, Steam 1h 40m, Netflix 1h 20m, WhatsApp 1h 00m;
 * - nine more only show after "View more": reddit.com 50m, twitch.tv 45m, Spotify 40m, facebook.com 35m,
 *   Telegram 30m, amazon.com 25m, chess.com 20m, cnn.com 15m, tiktok.com 10m;
 * - phpstorm, github.com and an unlisted app are productive or neutral and never show up.
 *
 * Not part of DatabaseSeeder on purpose: it depends on the meetings fake, which is local only.
 */
class AppsMeetingsReportSeeder extends Seeder
{
    private const string SESSION_PREFIX = 'seeded-usage-';

    /**
     * Samples per member, in the same order as the members MeetingsReportSeeder picks.
     *
     * @var list<array{daysAgo: int, samples: list<array{kind: UsageKind, identifier: string, seconds: int}>}>
     */
    private const array PLANS = [
        [
            'daysAgo' => 2,
            'samples' => [
                ['kind' => UsageKind::Website, 'identifier' => 'youtube.com', 'seconds' => 3600],
                ['kind' => UsageKind::Website, 'identifier' => 'https://www.YouTube.com/watch?v=seeded', 'seconds' => 1800],
                ['kind' => UsageKind::Application, 'identifier' => 'Steam', 'seconds' => 3000],
                ['kind' => UsageKind::Application, 'identifier' => 'PhpStorm', 'seconds' => 14400],
                ['kind' => UsageKind::Website, 'identifier' => 'github.com', 'seconds' => 3600],
                ['kind' => UsageKind::Website, 'identifier' => 'twitch.tv', 'seconds' => 2700],
                ['kind' => UsageKind::Website, 'identifier' => 'amazon.com', 'seconds' => 1500],
            ],
        ],
        [
            'daysAgo' => 3,
            'samples' => [
                ['kind' => UsageKind::Website, 'identifier' => 'instagram.com', 'seconds' => 5400],
                ['kind' => UsageKind::Website, 'identifier' => 'www.instagram.com', 'seconds' => 3600],
                ['kind' => UsageKind::Application, 'identifier' => 'Netflix', 'seconds' => 4800],
                ['kind' => UsageKind::Application, 'identifier' => 'WhatsApp', 'seconds' => 3600],
                ['kind' => UsageKind::Website, 'identifier' => 'reddit.com', 'seconds' => 3000],
                ['kind' => UsageKind::Application, 'identifier' => 'Spotify', 'seconds' => 2400],
                ['kind' => UsageKind::Website, 'identifier' => 'facebook.com', 'seconds' => 2100],
                ['kind' => UsageKind::Website, 'identifier' => 'cnn.com', 'seconds' => 900],
            ],
        ],
        [
            'daysAgo' => 1,
            'samples' => [
                ['kind' => UsageKind::Website, 'identifier' => 'youtube.com', 'seconds' => 1800],
                ['kind' => UsageKind::Application, 'identifier' => 'Steam', 'seconds' => 3000],
                ['kind' => UsageKind::Application, 'identifier' => 'Acme Internal Tool', 'seconds' => 1800],
                ['kind' => UsageKind::Application, 'identifier' => 'Telegram', 'seconds' => 1800],
                ['kind' => UsageKind::Website, 'identifier' => 'chess.com', 'seconds' => 1200],
                ['kind' => UsageKind::Website, 'identifier' => 'tiktok.com', 'seconds' => 600],
            ],
        ],
    ];

    /** Samples are stored as unsigned smallint seconds, so a long usage is split into chunks of this size. */
    private const int MAX_SAMPLE_SECONDS = 3600;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('This seeder depends on fake Google Calendar data and does not run in production.');

            return;
        }

        $this->call(MeetingsReportSeeder::class);

        $organization = Organization::query()->orderBy('id')->firstOrFail();

        /** @var Collection<int, User> $members */
        $members = $organization->users()
            ->wherePivot('role_id', '!=', $organization->roleIdFor(DefaultOrganizationRoles::OWNER))
            ->wherePivotNull('deactivated_at')
            ->orderBy('users.id')
            ->limit(count(self::PLANS))
            ->get();

        if ($members->count() < count(self::PLANS)) {
            return;
        }

        $organization->run(function () use ($members): void {
            foreach ($members->values() as $index => $member) {
                $this->seedUsage($member, self::PLANS[$index]);
            }
        });

        $this->command?->info(sprintf('Seeded app and site usage for %d members of "%s".', $members->count(), $organization->slug));
    }

    /** @param array{daysAgo: int, samples: list<array{kind: UsageKind, identifier: string, seconds: int}>} $plan */
    private function seedUsage(User $member, array $plan): void
    {
        $clientSessionId = self::SESSION_PREFIX . $member->id;
        $capturedAt      = CarbonImmutable::now('UTC')->subDays($plan['daysAgo'])->setTime(12, 0);

        TrackingSession::query()->where('client_session_id', $clientSessionId)->get()->each(function (TrackingSession $session): void {
            AppUsage::query()->where('tracking_session_id', $session->id)->delete();
            $session->delete();
        });

        $session = TrackingSession::factory()->startedBy($member)->create([
            'client_session_id' => $clientSessionId,
            'task_id'           => Task::query()->value('id') ?? Task::factory()->create()->id,
            'started_at'        => $capturedAt,
        ]);

        foreach ($plan['samples'] as $sample) {
            $this->storeSamples($session, $sample, $capturedAt);
        }
    }

    /** @param array{kind: UsageKind, identifier: string, seconds: int} $sample */
    private function storeSamples(TrackingSession $session, array $sample, CarbonImmutable $capturedAt): void
    {
        $remaining = $sample['seconds'];
        $minute    = 0;

        while ($remaining > 0) {
            $seconds = min($remaining, self::MAX_SAMPLE_SECONDS);

            AppUsage::factory()->forSession($session)->at($capturedAt->addMinutes($minute++))->create([
                'kind'       => $sample['kind'],
                'identifier' => $sample['identifier'],
                'seconds'    => $seconds,
            ]);

            $remaining -= $seconds;
        }
    }
}
