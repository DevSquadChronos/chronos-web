<?php

declare(strict_types = 1);

use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\TeamSummaryFlag;
use App\Models\User;
use App\Notifications\WeeklyTeamSummary;
use Illuminate\Mail\Markdown;

/** @param list<TeamSummaryRowDTO> $rows */
function weeklySummaryMail(array $rows): WeeklyTeamSummary
{
    return new WeeklyTeamSummary(
        organizationName: 'DevSquad',
        weekLabel: 'Mon, Nov 16 – Sun, Nov 22',
        reportsUrl: 'https://chronos.test/devsquad/reports?period=range&start=2026-11-16&end=2026-11-22&tab=overview',
        reasonRole: 'an admin',
        rows: $rows,
    );
}

test('the email shows the week, each person\'s hours against target and opens Reports for that week', function (): void {
    $mail = weeklySummaryMail([
        new TeamSummaryRowDTO(1, 'Diego Rocha', 148200, 144000),
        new TeamSummaryRowDTO(2, 'Elisa Prado', 3000, 126000),
    ])->toMail(User::factory()->make());

    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Your team last week')
        ->and($html)->toContain('Weekly team summary')
        ->toContain('Mon, Nov 16 – Sun, Nov 22')
        ->toContain('Diego Rocha')
        ->toContain('41h 10m')
        ->toContain('40h')
        ->toContain('0h 50m')
        ->toContain('35h')
        ->toContain('Open Reports')
        ->toMatch('#href="https://chronos\.test/devsquad/reports\?period=range&(amp;)?start=2026-11-16&(amp;)?end=2026-11-22&(amp;)?tab=overview"#')
        ->toMatch('#because you(\'|&\#0?39;)re an admin of DevSquad on Chronos#');
});

test('a member name written as a markdown link is shown as text, never as a link', function (): void {
    $html = (string) weeklySummaryMail([
        new TeamSummaryRowDTO(1, '[Win a prize](https://evil.example)', 3600, 144000),
    ])->toMail(User::factory()->make())->render();

    expect($html)->not->toContain('href="https://evil.example"')
        ->toContain('Win a prize');
});

test('the plain-text email keeps each person on one readable row with the Reports link', function (): void {
    $mail = weeklySummaryMail([
        new TeamSummaryRowDTO(1, 'Ana Souza', 1020, 144000, [TeamSummaryFlag::NoTracking, TeamSummaryFlag::BelowTarget]),
        new TeamSummaryRowDTO(2, 'Diego Rocha', 148200, 144000),
    ])->toMail(User::factory()->make());

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('| Ana Souza | 0h 17m | 40h | No tracking · Below target |')
        ->toContain('| Diego Rocha | 41h 10m | 40h | — |')
        ->toContain('https://chronos.test/devsquad/reports?period=range&start=2026-11-16&end=2026-11-22&tab=overview');
});
