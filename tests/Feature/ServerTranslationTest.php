<?php

declare(strict_types = 1);

use App\Actions\SuspiciousActivity\AlertAdminsOfSuspiciousCommand;
use App\Enums\Language;
use App\Enums\ScreenshotInterval;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

function serverTranslationInvitation(): OrganizationInvitationReceived
{
    return new OrganizationInvitationReceived(
        Organization::factory()->make(['name' => 'Acme Studio']),
        'https://example.test/invitations/abc123',
    );
}

function serverTranslationRenderedIn(string $locale): string
{
    App::setLocale($locale);

    $html = (string) serverTranslationInvitation()->toMail(new AnonymousNotifiable())->render();

    App::setLocale('en');

    return $html;
}

function serverTranslationLastSentHtml(): string
{
    return (string) Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
}

test('a controller toast speaks the saved language of the member', function (): void {
    $owner        = User::factory()->speaking(Language::Pt)->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->post(route('task-templates.store', ['organization' => $organization->slug]), [
            'name'  => 'Triagem de bugs',
            'tasks' => [['title' => 'Revisar o chamado']],
        ])
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Modelo de tarefa criado.');
});

test('an enum label follows the active language', function (string $locale, string $expected): void {
    App::setLocale($locale);

    expect(ScreenshotInterval::FiveMinutes->label())->toBe($expected);

    App::setLocale('en');
})->with([
    'portuguese' => ['pt', 'A cada 5 minutos'],
    'spanish'    => ['es', 'Cada 5 minutos'],
    'english'    => ['en', 'Every 5 minutes'],
]);

test('a sentence without a translation falls back to the english text', function (): void {
    App::setLocale('pt');

    expect(__('Nobody has translated this sentence yet.'))->toBe('Nobody has translated this sentence yet.');

    App::setLocale('en');
});

test('a notification sent to a portuguese member renders in portuguese', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    Notification::sendNow($user, serverTranslationInvitation());

    expect(serverTranslationLastSentHtml())
        ->toBe(serverTranslationRenderedIn('pt'))
        ->not->toBe(serverTranslationRenderedIn('en'));
});

test('a notification sent to a spanish member renders in spanish', function (): void {
    $user = User::factory()->speaking(Language::Es)->create();

    Notification::sendNow($user, serverTranslationInvitation());

    expect(serverTranslationLastSentHtml())
        ->toBe(serverTranslationRenderedIn('es'))
        ->not->toBe(serverTranslationRenderedIn('en'));
});

test('a notification sent to an anonymous recipient renders in english', function (): void {
    Notification::route('mail', 'guest@example.test')->notifyNow(serverTranslationInvitation());

    expect(serverTranslationLastSentHtml())->toBe(serverTranslationRenderedIn('en'));
});

test('a suspicious command alert is written in each admin language and leaves the locale unchanged', function (): void {
    Event::fake([AlertNotification::class]);

    $organization    = Organization::factory()->create();
    $portugueseAdmin = User::factory()->speaking(Language::Pt)->create();
    $spanishAdmin    = User::factory()->speaking(Language::Es)->create();

    $organization->users()->attach($portugueseAdmin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);
    $organization->users()->attach($spanishAdmin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    $member = User::factory()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    App::setLocale('en');

    $organization->run(function () use ($member): void {
        $event = SuspiciousActivityEvent::factory()->create(['user_id' => $member->id]);

        app(AlertAdminsOfSuspiciousCommand::class)->handle($event, 'history_tampering');
    });

    $alerts = Event::dispatched(AlertNotification::class)
        ->mapWithKeys(fn(array $arguments): array => [$arguments[0]->recipientId => $arguments[0]->broadcastWith()]);

    expect($alerts[$portugueseAdmin->id]['title'])->toBe('Comando suspeito detectado')
        ->and($alerts[$portugueseAdmin->id]['body'])->toContain('executou um comando suspeito')
        ->and($alerts[$spanishAdmin->id]['title'])->toBe('Comando sospechoso detectado')
        ->and($alerts[$spanishAdmin->id]['body'])->toContain('ejecutó un comando sospechoso')
        ->and(App::getLocale())->toBe('en');
});

test('role names are shown as stored whatever the member language', function (): void {
    $owner = User::factory()->withOrganization()->speaking(Language::Es)->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn($page) => $page->where('roles.0.label', 'Owner'));

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn($page) => $page->where('organizations.0.role', 'Owner'));
});

test('permission names and descriptions on the roles page follow the member language', function (Language $language, string $label, string $description): void {
    $owner = User::factory()->withOrganization()->speaking($language)->create();

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn($page) => $page
            ->where('permissions.0.label', $label)
            ->where('permissions.0.description', $description));
})->with([
    'portuguese' => [Language::Pt, 'Gerenciar configurações', 'Alterar configurações da organização'],
    'spanish'    => [Language::Es, 'Gestionar la configuración', 'Cambiar la configuración de la organización'],
    'english'    => [Language::En, 'Manage settings', 'Change organization settings'],
]);

test('connection failure messages are written in the active language', function (): void {
    App::setLocale('pt');

    expect(JiraConnectionFailed::authorizationFailed()->getMessage())->toBe('O Jira não foi conectado. Tente novamente.');
});

test('an invitation sent to an email address without an account uses the inviter language', function (): void {
    Notification::fake();

    $inviter = User::factory()->withOrganization()->speaking(Language::Pt)->create();

    actingAs($inviter)->post(route('invitations.store', ['organization' => $inviter->currentOrganization->slug]), [
        'emails' => ['new.person@example.test'],
        'role'   => DefaultOrganizationRoles::MEMBER,
    ]);

    Notification::assertSentOnDemand(
        OrganizationInvitationReceived::class,
        fn(OrganizationInvitationReceived $notification): bool => $notification->locale === 'pt',
    );
});

test('validation messages name the field in the active language', function (Language $language, string $fieldName): void {
    $user = User::factory()->speaking($language)->create();

    actingAs($user)->patch(route('language.update'), ['language' => 'fr'])->assertSessionHasErrors('language');

    expect(session('errors')->first('language'))->toContain($fieldName)->not->toContain('language');
})->with([
    'portuguese' => [Language::Pt, 'idioma'],
    'spanish'    => [Language::Es, 'idioma'],
]);

test('month and day names follow the active language', function (): void {
    app()->setLocale('pt');

    expect(Date::parse('2026-12-07')->translatedFormat('l, F'))->toBe('segunda-feira, dezembro');

    app()->setLocale('es');

    expect(Date::parse('2026-12-07')->translatedFormat('l, F'))->toBe('lunes, diciembre');

    app()->setLocale('en');

    expect(Date::parse('2026-12-07')->translatedFormat('l, F'))->toBe('Monday, December');
});
