<?php

declare(strict_types = 1);

namespace Tests\Support;

use App\Actions\Classification\ClassifyUsage;
use App\Actions\Reports\RankUnproductiveUsage;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** Test helpers for the Apps & meetings tab: the loaded prop, flagged meeting minutes and the usage data seam. */
final class AppsMeetings
{
    /**
     * The deferred `appsMeetings` prop, after the page has loaded it.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function payload(User $viewer, array $query = []): array
    {
        $payload = [];

        actingAs($viewer)
            ->get(reportsUrl($viewer->currentOrganization, ['tab' => 'apps-meetings', ...$query]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$payload): void {
                $page->loadDeferredProps(function (Assert $reloaded) use (&$payload): void {
                    $payload = $reloaded->toArray()['props']['appsMeetings'];
                });
            });

        return $payload;
    }

    /**
     * One flagged activity sample per minute from `$startsAt`, as the desktop app sends them while the person is in a call.
     * Only the minutes that fall inside the person's tracked time count as meeting time.
     */
    public static function recordMeeting(Organization $organization, User $person, string $startsAt, int $minutes, ?Project $project = null, MeetingApp $meetingApp = MeetingApp::Zoom): void
    {
        $start = CarbonImmutable::parse($startsAt, 'UTC');

        $organization->run(function () use ($person, $start, $minutes, $project, $meetingApp): void {
            $session = TrackingSession::factory()->startedBy($person)->create(
                $project instanceof Project ? ['task_id' => Task::factory()->create(['project_id' => $project->id])->id] : [],
            );

            Activity::factory()
                ->count($minutes)
                ->forSession($session)
                ->idle()
                ->inMeeting($meetingApp)
                ->sequence(fn(Sequence $sequence) => ['captured_at' => $start->addMinutes($sequence->index)])
                ->create();
        });
    }

    /** @param array<int, array{key: string, kind: string, name: string, seconds: int}>|null $items Null makes the usage source unavailable. */
    public static function fakeUnproductiveUsage(?array $items): void
    {
        $fake = new readonly class ($items, app(ClassifyUsage::class)) extends RankUnproductiveUsage {
            /** @param ?array<int, array{key: string, kind: 'website'|'application', name: string, seconds: int}> $items */
            public function __construct(private ?array $items, ClassifyUsage $classifyUsage)
            {
                parent::__construct($classifyUsage);
            }

            public function handle(array $userIds, DashboardWindowDTO $window): ?array
            {
                return $this->items;
            }
        };

        app()->instance(RankUnproductiveUsage::class, $fake);
    }
}
