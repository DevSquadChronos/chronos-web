<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Enums\QueuePriority;
use App\Models\PtoRequest;
use App\Models\User;
use App\Notifications\PtoRequestApproved;
use App\Notifications\PtoRequestDeclined;
use App\Notifications\PtoRequestSubmitted;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

/** The dates these tests request are fixed, so the clock stays before them. */
beforeEach(fn() => $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00')));

test('submitting several days sends one mail to each active approver and nobody else', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);
    $admin       = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $manager     = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $deactivated = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);
    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $requester = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $otherOrg  = User::factory()->withOrganization()->create();

    Notification::fake();

    actingAs($requester)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => ['2026-12-07', '2026-12-08', '2026-12-09']])->assertRedirect();

    Notification::assertSentTo([$owner, $admin, $manager], PtoRequestSubmitted::class, fn(PtoRequestSubmitted $n): bool => count($n->days) === 3);
    Notification::assertNotSentTo([$requester, $deactivated, $developer, $otherOrg], PtoRequestSubmitted::class);
    Notification::assertSentTimes(PtoRequestSubmitted::class, 3);
});

test('a custom role with the approve permission is notified', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);
    $custom = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $role   = $organization->roles()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();
    $role->rolePermissions()->create(['permission' => OrganizationPermission::ApproveTimeOff]);
    $requester = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    Notification::fake();
    actingAs($requester)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => ['2026-12-07']]);

    Notification::assertSentTo($custom, PtoRequestSubmitted::class);
});

test('a refused batch notifies nobody', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);
    $requester = activeMemberOf($organization);

    Notification::fake();
    actingAs($requester)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => ['2026-12-06']]);

    Notification::assertNothingSent();
});

test('the requester is notified when a request is approved or declined', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $toApprove                             = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-07']));
    $toDecline                             = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-08']));

    Notification::fake();
    actingAs($approver)->post(route('timeOff.approve', ['organization' => $organization->slug, 'ptoRequest' => $toApprove->id]));
    actingAs($approver)->post(route('timeOff.decline', ['organization' => $organization->slug, 'ptoRequest' => $toDecline->id]));

    Notification::assertSentTo($requester, PtoRequestApproved::class, fn(PtoRequestApproved $n): bool => $n->date->toDateString() === '2026-12-07');
    Notification::assertSentTo($requester, PtoRequestDeclined::class, fn(PtoRequestDeclined $n): bool => $n->date->toDateString() === '2026-12-08');
    Notification::assertNotSentTo($approver, PtoRequestApproved::class);
});

test('pto notifications are queued mail on the general notification queue', function (string $class): void {
    $notification = match ($class) {
        PtoRequestSubmitted::class => new PtoRequestSubmitted('Ana', ['2026-12-07'], 'https://example.test'),
        default                    => new $class(now()),
    };

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new User()))->toBe(['mail'])
        ->and($notification->toMail(new User())->subject)->not->toBeEmpty()
        ->and((new ReflectionClass($class))->getAttributes(Illuminate\Queue\Attributes\Queue::class)[0]->getArguments()[0])
        ->toBe(QueuePriority::GeneralNotification->value);
})->with([PtoRequestSubmitted::class, PtoRequestApproved::class, PtoRequestDeclined::class]);

test('the requested days are written in the language of the approver reading the mail', function (): void {
    $notification = new PtoRequestSubmitted('Ana', ['2026-12-07', '2026-12-08'], 'https://example.test');

    app()->setLocale('en');

    expect($notification->toMail(new User())->introLines[0])->toContain('Mon, Dec 7, 2026, Tue, Dec 8, 2026');

    app()->setLocale('es');

    expect($notification->toMail(new User())->introLines[0])->toContain('lun., dic. 7, 2026')->not->toContain('Mon');
});

test('the rejection mail says it was rejected and carries the reason only when there is one', function (): void {
    app()->setLocale('en');

    $withReason    = new PtoRequestDeclined(CarbonImmutable::parse('2026-12-07'), null, 'Sprint review that morning')->toMail(new User());
    $withoutReason = new PtoRequestDeclined(CarbonImmutable::parse('2026-12-07'))->toMail(new User());

    expect($withReason->subject)->toBe('Your time off request was rejected')
        ->and($withReason->introLines[0])->toBe('Your request for time off on Mon, Dec 7, 2026 was rejected.')
        ->and(html_entity_decode((string) $withReason->introLines[1]))->toBe('Reason: Sprint review that morning')
        ->and($withoutReason->introLines)->toBe(['Your request for time off on Mon, Dec 7, 2026 was rejected.']);
});

test('a reason is shown as typed, never as a link in the rejection mail', function (): void {
    app()->setLocale('en');

    $html = (string) new PtoRequestDeclined(CarbonImmutable::parse('2026-12-07'), null, '[Reset your password](https://evil.example) **now**')
        ->toMail(new User())
        ->render();

    expect($html)->not->toContain('href="https://evil.example"')
        ->not->toContain('<strong>')
        ->and(html_entity_decode(strip_tags($html)))->toContain('Reason: [Reset your password](https://evil.example) **now**');
});

test('a reason typed on several lines stays one line of the rejection mail, never a heading or code block', function (): void {
    app()->setLocale('en');

    $html = (string) new PtoRequestDeclined(CarbonImmutable::parse('2026-12-07'), null, "Busy week\n===\n\n    no cover")
        ->toMail(new User())
        ->render();

    expect($html)->not->toMatch('/<h1[^>]*>[^<]*Busy week/')
        ->not->toContain('<code>')
        ->and(html_entity_decode(strip_tags($html)))->toContain('Reason: Busy week === no cover');
});

test('the rejection mail of several days names the first and the last day', function (): void {
    app()->setLocale('en');

    $mail = new PtoRequestDeclined(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-09'))->toMail(new User());

    expect($mail->introLines)->toBe(['Your request for time off from Mon, Dec 7, 2026 to Wed, Dec 9, 2026 was rejected.']);
});
