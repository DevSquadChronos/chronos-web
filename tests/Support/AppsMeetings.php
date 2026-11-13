<?php

declare(strict_types = 1);

namespace Tests\Support;

use App\Actions\Classification\ClassifyUsage;
use App\Actions\Reports\MeasureMeetingTime;
use App\Actions\Reports\RankUnproductiveUsage;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;

use function Pest\Laravel\actingAs;

use Throwable;

/** Test helpers for the Apps & meetings tab: the loaded prop and the two data seams. */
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

    /** @param array<int, ?int>|null $secondsByUser Null makes the meeting source unavailable; a null value means that person has no calendar data.
     * @throws Throwable
     */
    public static function fakeMeetingSeconds(?array $secondsByUser): void
    {
        $mock = Mockery::mock(MeasureMeetingTime::class);
        $mock->shouldReceive('handle')->andReturn($secondsByUser);

        app()->instance(MeasureMeetingTime::class, $mock);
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
