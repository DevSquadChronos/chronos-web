<?php

declare(strict_types = 1);

use App\Actions\SuspiciousActivity\RecordSuspiciousActivityOccurrence;
use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventStatus;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\SuspiciousCommandRule;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

function recordSuspiciousOccurrence(User $member, SuspiciousActivityPattern $pattern, string $occurredAt, ?string $clientEventId = null, ?array $details = null, ?string $subject = null): void
{
    app(RecordSuspiciousActivityOccurrence::class)->handle(
        $member->id,
        $pattern,
        $clientEventId ?? Str::uuid()->toString(),
        CarbonImmutable::parse($occurredAt),
        $details,
        $subject,
    );
}

test('repeated triggers inside the window are merged into one event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        foreach (['10:00:00', '10:00:40', '10:01:20', '10:02:00'] as $time) {
            recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, "2026-11-10 {$time}");
        }

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->pattern)->toBe(SuspiciousActivityPattern::SuspiciousCommand)
            ->and($event->user_id)->toBe($member->id)
            ->and($event->occurrences)->toBe(4)
            ->and($event->started_at->toDateTimeString())->toBe('2026-11-10 10:00:00')
            ->and($event->last_occurred_at->toDateTimeString())->toBe('2026-11-10 10:02:00')
            ->and(SuspiciousActivityOccurrence::query()->where('suspicious_activity_event_id', $event->id)->count())->toBe(4);
    });
});

test('a trigger exactly one window after the first starts a new event', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:00:00');
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:05:00');

        expect(SuspiciousActivityEvent::query()->orderBy('started_at')->pluck('occurrences')->all())->toBe([1, 1]);
    });
});

test('the window follows the configured length', function (): void {
    config(['tracking.suspicious_activity_dedup_seconds' => 60]);

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:00:00');
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:02:00');

        expect(SuspiciousActivityEvent::query()->count())->toBe(2);
    });
});

test('triggers ten minutes apart are separate events', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:00:00');
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:10:00');

        expect(SuspiciousActivityEvent::query()->count())->toBe(2);
    });
});

test('different patterns in the same minute are separate events', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:00:00');
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::GitRemoteChanged, '2026-11-10 10:00:30');

        expect(SuspiciousActivityEvent::query()->pluck('pattern')->map->value->sort()->values()->all())
            ->toBe(['external_device', 'git_remote_changed']);
    });
});

test('triggers by different people are never merged', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:00:00');
        recordSuspiciousOccurrence($colleague, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:00:10');

        expect(SuspiciousActivityEvent::query()->pluck('user_id')->sort()->values()->all())
            ->toBe(collect([$member->id, $colleague->id])->sort()->values()->all());
    });
});

test('a replayed occurrence is recorded once', function (): void {
    $organization  = Organization::factory()->create();
    $member        = activeMemberOf($organization);
    $clientEventId = Str::uuid()->toString();

    $organization->run(function () use ($member, $clientEventId): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', $clientEventId);
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', $clientEventId);

        expect(SuspiciousActivityOccurrence::query()->count())->toBe(1)
            ->and(SuspiciousActivityEvent::query()->sole()->occurrences)->toBe(1);
    });
});

test('an earlier occurrence delivered late joins the event and moves its start back', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:03:00');
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:01:00');

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->occurrences)->toBe(2)
            ->and($event->started_at->toDateTimeString())->toBe('2026-11-10 10:01:00')
            ->and($event->last_occurred_at->toDateTimeString())->toBe('2026-11-10 10:03:00');
    });
});

test('details are stored encrypted and never serialized', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['command' => 'cat ~/.ssh/id_rsa']);

        $occurrence = SuspiciousActivityOccurrence::query()->sole();

        expect($occurrence->details)->toBe(['command' => 'cat ~/.ssh/id_rsa'])
            ->and($occurrence->toArray())->not->toHaveKey('details')
            ->and(SuspiciousActivityOccurrence::query()->toBase()->value('details'))->not->toContain('id_rsa');
    });
});

test('a new event stores the severity and rule of its trigger and starts open', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'chronos_tampering', 'command' => 'launchctl unload chronos']);

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->severity)->toBe(SecurityEventSeverity::High)
            ->and($event->command_rule)->toBe(SuspiciousCommandRule::ChronosTampering)
            ->and($event->subject)->toBeNull()
            ->and($event->status)->toBe(SecurityEventStatus::Open);
    });
});

test('a new event stores the subject it was reported with', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ExternalDevice, '2026-11-10 10:00:00', subject: 'KINGSTON');

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->subject)->toBe('KINGSTON')
            ->and($event->severity)->toBe(SecurityEventSeverity::High)
            ->and($event->command_rule)->toBeNull();
    });
});

test('a command with an unknown rule is medium severity with no rule', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'something_new']);

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->severity)->toBe(SecurityEventSeverity::Medium)
            ->and($event->command_rule)->toBeNull();
    });
});

test('a more severe trigger merged into the event raises its severity and takes over the rule', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'history_tampering']);
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:01:00', details: ['rule' => 'chronos_tampering']);

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->occurrences)->toBe(2)
            ->and($event->severity)->toBe(SecurityEventSeverity::High)
            ->and($event->command_rule)->toBe(SuspiciousCommandRule::ChronosTampering);
    });
});

test('a less severe trigger merged into the event changes neither severity nor rule', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'chronos_tampering']);
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:01:00', details: ['rule' => 'history_tampering']);

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->severity)->toBe(SecurityEventSeverity::High)
            ->and($event->command_rule)->toBe(SuspiciousCommandRule::ChronosTampering);
    });
});

test('a trigger merged into a reviewed event keeps it reviewed', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $reviewer     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $organization->run(function () use ($member, $reviewer): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:00:00');

        SuspiciousActivityEvent::query()->sole()->forceFill([
            'status'            => SecurityEventStatus::Reviewed,
            'status_changed_by' => $reviewer->id,
            'status_changed_at' => now(),
        ])->save();

        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::ArtificialActivity, '2026-11-10 10:01:00');

        $event = SuspiciousActivityEvent::query()->sole();

        expect($event->occurrences)->toBe(2)
            ->and($event->status)->toBe(SecurityEventStatus::Reviewed)
            ->and($event->status_changed_by)->toBe($reviewer->id);
    });
});

test('a more severe trigger merged into a dismissed event reopens it and returns it for the alert', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $reviewer     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $organization->run(function () use ($member, $reviewer): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'history_tampering']);

        SuspiciousActivityEvent::query()->sole()->forceFill([
            'status'            => SecurityEventStatus::Dismissed,
            'status_changed_by' => $reviewer->id,
            'status_changed_at' => now(),
        ])->save();

        $reopened = app(RecordSuspiciousActivityOccurrence::class)->handle(
            $member->id,
            SuspiciousActivityPattern::SuspiciousCommand,
            Str::uuid()->toString(),
            CarbonImmutable::parse('2026-11-10 10:04:00'),
            ['rule' => 'chronos_tampering'],
        );

        $event = SuspiciousActivityEvent::query()->sole();

        expect($reopened?->is($event))->toBeTrue()
            ->and($event->occurrences)->toBe(2)
            ->and($event->severity)->toBe(SecurityEventSeverity::High)
            ->and($event->status)->toBe(SecurityEventStatus::Open)
            ->and($event->status_changed_by)->toBeNull()
            ->and($event->status_changed_at)->toBeNull();
    });
});

test('a less severe trigger merged into a dismissed event leaves it dismissed', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:00:00', details: ['rule' => 'chronos_tampering']);

        SuspiciousActivityEvent::query()->sole()->forceFill(['status' => SecurityEventStatus::Dismissed])->save();

        recordSuspiciousOccurrence($member, SuspiciousActivityPattern::SuspiciousCommand, '2026-11-10 10:04:00', details: ['rule' => 'history_tampering']);

        expect(SuspiciousActivityEvent::query()->sole()->status)->toBe(SecurityEventStatus::Dismissed);
    });
});

test('the computer name is kept with the trigger, and a replay does not change it', function (): void {
    $organization  = Organization::factory()->create();
    $member        = activeMemberOf($organization);
    $clientEventId = Str::uuid()->toString();

    $organization->run(function () use ($member, $clientEventId): void {
        $record = app(RecordSuspiciousActivityOccurrence::class);

        $record->handle($member->id, SuspiciousActivityPattern::SuspiciousCommand, $clientEventId, CarbonImmutable::parse('2026-11-10 10:00:00'), computerName: 'FIRST-MBP');
        $record->handle($member->id, SuspiciousActivityPattern::SuspiciousCommand, $clientEventId, CarbonImmutable::parse('2026-11-10 10:00:00'), computerName: 'SECOND-MBP');

        expect(SuspiciousActivityOccurrence::query()->sole()->computer_name)->toBe('FIRST-MBP');
    });
});
