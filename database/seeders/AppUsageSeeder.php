<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\UsageClassification;
use App\Enums\UsageKind;
use App\Models\AppUsage;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeds the app and site usage the tracker reports, so QA can exercise the
 * productive / unproductive / neutral classification.
 *
 * The dev account gets fixed profiles, cycled from its newest session, so each
 * kind of day is easy to find. Other members get a random profile per session.
 * Sessions that already have usage are skipped, so running it twice is safe.
 */
class AppUsageSeeder extends Seeder
{
    private const string QA_EMAIL = 'dev@devsquad.com';

    private const int QA_DAYS_OF_HISTORY = 30;

    private const int OTHER_DAYS_OF_HISTORY = 7;

    private const int REPORT_INTERVAL_SECONDS = 600;

    private const int MIN_ENTRIES_PER_REPORT = 3;

    private const int MAX_ENTRIES_PER_REPORT = 6;

    private const int INSERT_CHUNK = 500;

    /**
     * Share of reported time per classification (the rest is neutral), and how
     * much of the tracked time the tracker claims to have seen. A factor above
     * 1 over-reports, which is what the 100% cap on the unproductive share is for.
     *
     * @var array<string, array{productive: int, unproductive: int, factor: float}>
     */
    private const array PROFILES = [
        'focused'       => ['productive' => 80, 'unproductive' => 5, 'factor' => 1.0],
        'mixed'         => ['productive' => 45, 'unproductive' => 35, 'factor' => 1.0],
        'distracted'    => ['productive' => 10, 'unproductive' => 80, 'factor' => 1.0],
        'neutral-only'  => ['productive' => 0, 'unproductive' => 0, 'factor' => 1.0],
        'over-reported' => ['productive' => 0, 'unproductive' => 80, 'factor' => 1.5],
    ];

    /**
     * Entries the catalog does not list outright, to probe how matching behaves.
     * Sites are stored as the tracker sends them: lowercase, with no scheme or path.
     *
     * @var array<string, list<array{kind: UsageKind, identifier: string}>>
     */
    private const array EDGE_CASES = [
        'productive' => [
            ['kind' => UsageKind::Website, 'identifier' => 'gist.github.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'www.github.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'myteam.atlassian.net'],
        ],
        'unproductive' => [
            ['kind' => UsageKind::Website, 'identifier' => 'm.youtube.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'www.facebook.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'old.reddit.com'],
        ],
        'neutral' => [
            ['kind' => UsageKind::Website, 'identifier' => 'notgithub.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'fakefacebook.com'],
            ['kind' => UsageKind::Website, 'identifier' => 'github.com.example.org'],
            ['kind' => UsageKind::Website, 'identifier' => 'wikipedia.org'],
            ['kind' => UsageKind::Website, 'identifier' => 'google.com'],
            ['kind' => UsageKind::Application, 'identifier' => 'mailchimp'],
            ['kind' => UsageKind::Application, 'identifier' => 'finder'],
            ['kind' => UsageKind::Application, 'identifier' => 'calculator'],
            ['kind' => UsageKind::Application, 'identifier' => 'system settings'],
        ],
    ];

    /** @var array<string, list<array{kind: UsageKind, identifier: string}>>|null */
    private ?array $pools = null;

    public function run(): void
    {
        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->get();

        foreach ($organizations as $organization) {
            $this->seedOrganization($organization);
        }
    }

    private function seedOrganization(Organization $organization): void
    {
        $qaUserId = User::query()->where('email', self::QA_EMAIL)->value('id');
        $qaUserId = is_int($qaUserId) ? $qaUserId : null;

        $organization->run(function () use ($organization, $qaUserId): void {
            if (!is_null($qaUserId)) {
                $this->seedQaUser($organization, $qaUserId);
            }

            $this->seedOtherMembers($organization, $qaUserId);
        });
    }

    private function seedQaUser(Organization $organization, int $userId): void
    {
        $profiles = array_keys(self::PROFILES);

        $this->withoutUsage(CarbonImmutable::now()->subDays(self::QA_DAYS_OF_HISTORY))
            ->where('user_id', $userId)
            ->orderByDesc('started_at')
            ->get()
            ->each(fn(TrackingSession $session, int $index) => $this->seedSession($organization, $session, $profiles[$index % count($profiles)]));
    }

    private function seedOtherMembers(Organization $organization, ?int $qaUserId): void
    {
        $profiles = array_keys(self::PROFILES);

        $this->withoutUsage(CarbonImmutable::now()->subDays(self::OTHER_DAYS_OF_HISTORY))
            ->when(!is_null($qaUserId), fn(Builder $query) => $query->where('user_id', '!=', $qaUserId))
            ->lazyById(200)
            ->each(fn(TrackingSession $session) => $this->seedSession($organization, $session, $profiles[array_rand($profiles)]));
    }

    /** @return Builder<TrackingSession> */
    private function withoutUsage(CarbonImmutable $since): Builder
    {
        return TrackingSession::query()
            ->where('started_at', '>=', $since)
            ->where('duration_seconds', '>', 0)
            ->whereNotIn('id', AppUsage::query()->select('tracking_session_id'));
    }

    private function seedSession(Organization $organization, TrackingSession $session, string $profile): void
    {
        $startedAt = CarbonImmutable::instance($session->started_at);
        $total     = $session->totalTrackedSeconds();
        $now       = now();
        $rows      = [];

        for ($offset = 0; $offset < $total; $offset += self::REPORT_INTERVAL_SECONDS) {
            $window     = min(self::REPORT_INTERVAL_SECONDS, $total - $offset);
            $capturedAt = $startedAt->addSeconds($offset + $window)->utc()->format('Y-m-d H:i:s');

            foreach ($this->entriesFor($profile, $window) as $entry) {
                $rows[] = [
                    'organization_id'     => $organization->id,
                    'tracking_session_id' => $session->id,
                    'kind'                => $entry['kind']->value,
                    'identifier'          => $entry['identifier'],
                    'seconds'             => $entry['seconds'],
                    'captured_at'         => $capturedAt,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ];
            }
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            AppUsage::query()->insert($chunk);
        }
    }

    /** @return list<array{kind: UsageKind, identifier: string, seconds: int}> */
    private function entriesFor(string $profile, int $windowSeconds): array
    {
        $settings = self::PROFILES[$profile];
        $count    = random_int(self::MIN_ENTRIES_PER_REPORT, self::MAX_ENTRIES_PER_REPORT);
        $budget   = max($count, (int) round($windowSeconds * $settings['factor']));
        $picked   = [];

        while (count($picked) < $count) {
            $pool  = $this->pool($this->rollClassification($settings));
            $entry = $pool[array_rand($pool)];

            $picked[$entry['kind']->value . '|' . $entry['identifier']] = $entry;
        }

        $each = intdiv($budget, $count);
        $rest = $budget - $each * $count;

        return array_values(array_map(
            static fn(array $entry, int $position): array => [...$entry, 'seconds' => $each + ($position === 0 ? $rest : 0)],
            $picked,
            range(0, $count - 1),
        ));
    }

    /** @param array{productive: int, unproductive: int, factor: float} $settings */
    private function rollClassification(array $settings): UsageClassification
    {
        $roll = random_int(1, 100);

        return match (true) {
            $roll <= $settings['productive']                             => UsageClassification::Productive,
            $roll <= $settings['productive'] + $settings['unproductive'] => UsageClassification::Unproductive,
            default                                                      => UsageClassification::Neutral,
        };
    }

    /** @return list<array{kind: UsageKind, identifier: string}> */
    private function pool(UsageClassification $classification): array
    {
        $this->pools ??= [
            'productive'   => $this->catalogEntries('productive'),
            'unproductive' => $this->catalogEntries('unproductive'),
            'neutral'      => self::EDGE_CASES['neutral'],
        ];

        return $this->pools[$classification->value];
    }

    /** @return list<array{kind: UsageKind, identifier: string}> */
    private function catalogEntries(string $group): array
    {
        /** @var array<string, array{sites: list<string>, apps: list<string>}> $categories */
        $categories = config()->array("usage_classification.$group");
        $entries    = self::EDGE_CASES[$group];

        foreach ($categories as $category) {
            foreach ($category['sites'] as $site) {
                $entries[] = ['kind' => UsageKind::Website, 'identifier' => $site];
            }

            foreach ($category['apps'] as $app) {
                $entries[] = ['kind' => UsageKind::Application, 'identifier' => $app];
            }
        }

        return $entries;
    }
}
