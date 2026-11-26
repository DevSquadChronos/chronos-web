<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\TeamSummary\BuildWeeklyTeamSummary;
use App\Actions\TeamSummary\ResolveTeamSummaryRecipients;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\DashboardPeriod;
use App\Enums\ReportPeriod;
use App\Enums\ReportTab;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\WeeklyTeamSummary;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('team-summaries:send')]
#[Description('Email last week\'s team summary to admins and project managers on Monday from 07:00 in each organization\'s time zone')]
class SendWeeklyTeamSummaries extends Command
{
    private const string CLAIM_PREFIX = 'weekly-team-summary:';

    private const int SEND_FROM_HOUR = 7;

    private int $sent = 0;

    private int $skipped = 0;

    private int $failedRecipients = 0;

    public function handle(BuildWeeklyTeamSummary $buildSummary, ResolveTeamSummaryRecipients $resolveRecipients): int
    {
        $organizations = 0;
        $failed        = 0;

        Organization::query()->each(function (Organization $organization) use ($buildSummary, $resolveRecipients, &$organizations, &$failed): void {
            $now = CarbonImmutable::now($organization->resolvedTimezone());

            if (!$now->isMonday() || $now->hour < self::SEND_FROM_HOUR) {
                return;
            }

            $organizations++;

            try {
                $organization->run(fn() => $this->sendFor($organization, $now, $buildSummary, $resolveRecipients));
            } catch (Throwable $exception) {
                $failed++;

                Log::error('team-summaries:send failed for organization', [
                    'organization_id' => $organization->id,
                    'exception'       => $exception,
                ]);
            }
        });

        Log::info('team-summaries:send complete', [
            'organizations'     => $organizations,
            'sent'              => $this->sent,
            'skipped'           => $this->skipped,
            'failed'            => $failed,
            'failed_recipients' => $this->failedRecipients,
        ]);

        $this->info("Sent {$this->sent} weekly team summary email(s) across {$organizations} organization(s); {$this->skipped} skipped; {$failed} organization(s) and {$this->failedRecipients} recipient(s) failed.");

        return self::SUCCESS;
    }

    private function sendFor(Organization $organization, CarbonImmutable $now, BuildWeeklyTeamSummary $buildSummary, ResolveTeamSummaryRecipients $resolveRecipients): void
    {
        $monday = $now->subWeek()->startOfWeek(CarbonImmutable::MONDAY);
        $sunday = $monday->addDays(6);
        $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, $monday->toDateString(), $sunday->toDateString(), $now->timezoneName);

        $recipients = array_values(array_filter(
            $resolveRecipients->handle($organization),
            fn(array $recipient) => !Cache::has($this->claimKey($organization, $recipient['user'], $monday)),
        ));

        if ($recipients === []) {
            return;
        }

        $memberIds = array_values(array_unique(array_merge(...array_map(fn(array $recipient) => $recipient['memberIds'], $recipients))));
        $rows      = $buildSummary->handle($organization, $memberIds, $window);

        $weekLabel  = $monday->format('D, M j') . ' – ' . $sunday->format('D, M j');
        $reportsUrl = route('reports.index', [
            'organization' => $organization->slug,
            'period'       => ReportPeriod::Range->value,
            'start'        => $monday->toDateString(),
            'end'          => $sunday->toDateString(),
            'tab'          => ReportTab::Overview->value,
        ]);

        foreach ($recipients as $recipient) {
            $claimKey      = $this->claimKey($organization, $recipient['user'], $monday);
            $recipientRows = array_values(array_intersect_key($rows, array_flip($recipient['memberIds'])));

            if (!Cache::add($claimKey, true, now()->addDays(8))) {
                continue;
            }

            if (!array_any($recipientRows, fn(TeamSummaryRowDTO $row) => $row->trackedSeconds > 0)) {
                $this->skipped++;

                continue;
            }

            try {
                $recipient['user']->notify(new WeeklyTeamSummary(
                    organizationName: $organization->name,
                    weekLabel: $weekLabel,
                    reportsUrl: $reportsUrl,
                    reasonRole: match ($recipient['role']) {
                        DefaultOrganizationRoles::OWNER   => 'the owner',
                        DefaultOrganizationRoles::MANAGER => 'a project manager',
                        default                           => 'an admin',
                    },
                    rows: $recipientRows,
                    coversOwnProjects: $recipient['role'] === DefaultOrganizationRoles::MANAGER,
                ));

                $this->sent++;
            } catch (Throwable $exception) {
                Cache::forget($claimKey);
                $this->failedRecipients++;

                Log::error('team-summaries:send failed for recipient', [
                    'organization_id' => $organization->id,
                    'user_id'         => $recipient['user']->id,
                    'exception'       => $exception,
                ]);
            }
        }
    }

    private function claimKey(Organization $organization, User $user, CarbonImmutable $monday): string
    {
        return self::CLAIM_PREFIX . "{$organization->id}:{$user->id}:{$monday->toDateString()}";
    }
}
