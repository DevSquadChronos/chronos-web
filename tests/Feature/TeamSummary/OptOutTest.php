<?php

declare(strict_types = 1);

use App\Models\MemberPreference;
use App\Models\Organization;
use App\Models\Project;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => Notification::fake());

test('someone who turned the summary off does not get it', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $owner = summaryMember($organization, 'Olivia Owner', DefaultOrganizationRoles::OWNER);
    MemberPreference::factory()->weeklyTeamSummaryDisabled()->create(['user_id' => $admin->id]);
    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    expect(summariesSentTo($admin))->toBeEmpty()
        ->and(summariesSentTo($owner))->toHaveCount(1);
});

test('turning it off stops it in every organization', function (): void {
    ['admin' => $admin, 'organization' => $first, 'project' => $firstProject] = summaryOrganization();

    summaryWorkWeek($first, summaryMember($first, 'Pia First'), $firstProject);

    $second = Organization::factory()->inTimezone('America/Sao_Paulo')->create();
    $second->users()->attach($admin, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::ADMIN)]);
    $secondProject = $second->run(fn() => Project::factory()->create());
    summaryWorkWeek($second, summaryMember($second, 'Sam Second'), $secondProject);

    MemberPreference::factory()->weeklyTeamSummaryDisabled()->create(['user_id' => $admin->id]);

    summarySend();

    expect(summariesSentTo($admin))->toBeEmpty();
});

test('the email links to the profile settings where it can be turned off', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    $html = (string) summariesSentTo($admin)[0]->toMail($admin)->render();

    expect($html)->toContain('Manage email settings')
        ->toContain('href="' . route('profile.edit') . '#email-notifications"')
        ->toContain('Open Chronos');
});

test('other emails keep their footer without the settings link', function (): void {
    ['admin' => $admin, 'organization' => $organization] = summaryOrganization();

    $html = (string) new OrganizationInvitationReceived($organization, 'https://chronos.test/invite')->toMail($admin)->render();

    expect($html)->not->toContain('Manage email settings')
        ->toContain('Open Chronos');
});
