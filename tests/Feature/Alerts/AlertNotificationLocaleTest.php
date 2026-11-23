<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Enums\AlertRecipient;
use App\Enums\Language;
use App\Events\AlertNotification;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Event;

/**
 * @param array<string, mixed> $alertAttributes
 * @return array{App\Models\Organization, App\Models\User, App\Models\Alert}
 */
function localizedHoursFixture(Language $language, array $alertAttributes = []): array
{
    [$organization, $member, $alert] = hoursFixture(7200);

    $member->update(['language' => $language]);

    $organization->run(fn() => $alert->update([
        'name_translations'    => ['pt' => 'Verificação de horas', 'es' => 'Revisión de horas'],
        'message_translations' => [
            'pt' => 'Você registrou {hours} em {task}.',
            'es' => 'Has registrado {hours} en {task}.',
        ],
        ...$alertAttributes,
    ]));

    return [$organization, $member, $alert];
}

test('delivers the hours-on-task alert in the recipient language', function (Language $language, string $title, string $body): void {
    [$organization, $member] = localizedHoursFixture($language);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->kind === AlertNotificationKind::HoursOnTask
        && $event->title === $title
        && $event->body === $body);
})->with([
    'portuguese' => [Language::Pt, 'Verificação de horas', 'Você registrou 2h em Design system audit.'],
    'spanish'    => [Language::Es, 'Revisión de horas', 'Has registrado 2h en Design system audit.'],
    'english'    => [Language::En, 'Hourly check-in', 'You have added 2h to Design system audit. Keep the description up to date.'],
]);

test('each recipient of one crossing gets their own language', function (): void {
    [$organization, $member] = localizedHoursFixture(Language::Pt, [
        'recipients' => [AlertRecipient::Member, AlertRecipient::Admin],
    ]);

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['language' => Language::Es]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 2);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->title === 'Verificação de horas'
        && str_contains($event->id, '-pt-'));
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $admin->id
        && $event->title === 'Revisión de horas'
        && str_contains($event->id, '-es-'));
});

test('keeps the broadcast payload shape', function (): void {
    [$organization, $member] = localizedHoursFixture(Language::Pt);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, function (AlertNotification $event) use ($organization): bool {
        $payload = $event->broadcastWith();

        return array_keys($payload) === ['id', 'kind', 'title', 'body', 'organizationSlug', 'taskId']
            && $payload['organizationSlug'] === $organization->slug;
    });
});

test('clamps a composed body to the desktop limit', function (): void {
    [$organization] = hoursFixture(7200);

    $organization->run(function (): void {
        $alert = App\Models\Alert::query()->firstOrFail();
        $alert->update(['message' => str_repeat('{task} ', 28)]);
        App\Models\Task::query()->update(['title' => str_repeat('t', 255)]);
    });

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => mb_strlen($event->body) >= 1000 && mb_strlen($event->body) <= 1024);
});

test('falls back to English when the recipient language has no variant', function (): void {
    [$organization] = localizedHoursFixture(Language::Pt, ['name_translations' => ['es' => 'Revisión de horas'], 'message_translations' => null]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Hourly check-in'
        && $event->body === 'You have added 2h to Design system audit. Keep the description up to date.');
});

test('a member who never reported a language gets English and the alert still sends', function (): void {
    [$organization, $member, $alert] = hoursFixture(7200);

    $organization->run(fn() => $alert->update(['name_translations' => ['pt' => 'Verificação de horas']]));

    expect($member->fresh()->language)->toBe(Language::En);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Hourly check-in');
});

test('a variant missing a placeholder still sends', function (): void {
    [$organization] = localizedHoursFixture(Language::Es, ['message_translations' => ['es' => 'Sin marcadores']]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->body === 'Sin marcadores');
});

test('a language change reported through the API applies to the next alert', function (): void {
    [$organization, $member] = localizedHoursFixture(Language::Pt);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson('/api/auth/language', ['language' => 'es'])->assertOk();

    $organization->run(fn() => App\Models\TimeEntry::factory()->create([
        'project_id'       => App\Models\Project::query()->firstOrFail()->id,
        'task_id'          => App\Models\Task::query()->firstOrFail()->id,
        'user_id'          => $member->id,
        'tracked_seconds'  => 7200,
        'captured_seconds' => 7200,
    ]));

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Verificação de horas');
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Revisión de horas');
});

test('reads each recipient language once however many alerts cross', function (): void {
    [$organization, $member] = hoursFixture(7200);

    $organization->run(function () use ($member): void {
        $project = App\Models\Project::query()->firstOrFail();

        App\Models\Task::factory()->count(5)->create(['project_id' => $project->id])->each(
            fn(App\Models\Task $task) => App\Models\TimeEntry::factory()->create([
                'project_id'       => $project->id,
                'task_id'          => $task->id,
                'user_id'          => $member->id,
                'tracked_seconds'  => 7200,
                'captured_seconds' => 7200,
            ])
        );
    });

    Event::fake([AlertNotification::class]);

    $queries = capturedQueries(fn() => runEvaluate($organization));

    Event::assertDispatchedTimes(AlertNotification::class, 6);
    expect(array_filter($queries, fn(string $sql): bool => str_contains($sql, 'select `id`, `language`')))->toBeEmpty();
});
