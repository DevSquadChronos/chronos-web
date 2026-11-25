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

/** @param list<TeamSummaryRowDTO> $rows */
function weeklySummaryHtml(array $rows): string
{
    return (string) weeklySummaryMail($rows)->toMail(User::factory()->make())->render();
}

test('the email counts the whole team, lists only the people who need attention and opens Reports for that week', function (): void {
    $html = weeklySummaryHtml([
        new TeamSummaryRowDTO(1, 'Ana Souza', 1020, 144000, [TeamSummaryFlag::NoTracking, TeamSummaryFlag::BelowTarget]),
        new TeamSummaryRowDTO(2, 'Bruno Lima', 144000, 144000, [TeamSummaryFlag::HighManualTime]),
        new TeamSummaryRowDTO(3, 'Diego Rocha', 148200, 144000),
    ]);

    expect($html)->toContain('Weekly team summary')
        ->toContain('Your team last week')
        ->toContain('Needs attention (2)')
        ->toContain('1 on track · 2 need attention')
        ->toContain('Mon, Nov 16 – Sun, Nov 22')
        ->toContain('No tracking 1 · Below target 1 · High manual time 1')
        ->toContain('Ana Souza')
        ->toContain('0h 17m')
        ->toContain('Bruno Lima')
        ->not->toContain('Diego Rocha')
        ->not->toContain('more people need attention')
        ->toContain('Open Reports')
        ->toMatch('#href="https://chronos\.test/devsquad/reports\?period=range&(amp;)?start=2026-11-16&(amp;)?end=2026-11-22&(amp;)?tab=overview"#')
        ->toMatch('#because you(\'|&\#0?39;)re an admin of DevSquad on Chronos#');
});

test('only the first ten people who need attention are listed, the rest are counted', function (): void {
    $rows = [];

    foreach (range(1, 12) as $index) {
        $rows[] = new TeamSummaryRowDTO($index, sprintf('Person %02d', $index), 0, 144000, [TeamSummaryFlag::BelowTarget]);
    }

    $html = weeklySummaryHtml($rows);

    expect($html)->toContain('Needs attention (12)')
        ->toContain('Person 10')
        ->not->toContain('Person 11')
        ->toContain('+2 more people need attention. See everyone in Reports.');
});

test('a week with nobody flagged shows the counts without a table', function (): void {
    $mail = weeklySummaryMail([new TeamSummaryRowDTO(1, 'Diego Rocha', 148200, 144000)])->toMail(User::factory()->make());
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Your team last week')
        ->and($html)->toContain('Everyone is on track')
        ->toContain('1 on track · 0 need attention')
        ->not->toContain('Diego Rocha')
        ->not->toContain('class="table"');
});

test('a member name written as a markdown link is shown as text, never as a link', function (): void {
    $html = weeklySummaryHtml([
        new TeamSummaryRowDTO(1, '[Win a prize](https://evil.example)', 3600, 144000, [TeamSummaryFlag::BelowTarget]),
    ]);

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
        ->toContain('No tracking 1 · Below target 1 · High manual time 0')
        ->toContain('https://chronos.test/devsquad/reports?period=range&start=2026-11-16&end=2026-11-22&tab=overview');
});

test('the overview adds up the week: hours against target, change since last week, manual share, hours by day and top projects', function (): void {
    $week = ['2026-11-16' => 0, '2026-11-17' => 0, '2026-11-18' => 0, '2026-11-19' => 0, '2026-11-20' => 0, '2026-11-21' => 0, '2026-11-22' => 0];

    $mail = weeklySummaryMail([
        new TeamSummaryRowDTO(1, 'Ana Souza', 36000, 144000, [TeamSummaryFlag::BelowTarget], manualSeconds: 7200, previousSeconds: 54000, dailySeconds: [...$week, '2026-11-16' => 36000], projectSeconds: ['Hermes' => 36000]),
        new TeamSummaryRowDTO(2, 'Diego Rocha', 144000, 144000, previousSeconds: 108000, dailySeconds: [...$week, '2026-11-16' => 28800, '2026-11-17' => 57600, '2026-11-18' => 57600], projectSeconds: ['Apollo' => 108000, 'Hermes' => 36000]),
    ])->toMail(User::factory()->make());

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toMatch('/Hours tracked\s+50h\s+of 80h target\s+·\s+63%/u')
        ->toMatch('/Vs previous week\s+▲\x{FE0E}? 11%\s+45h the week before/u')
        ->toMatch('/Manual time\s+4%\s+2h added by hand/u')
        ->toContain('Mon · 18h')
        ->toContain('Tue · 16h')
        ->toContain('Sun · 0h')
        ->toContain('Busiest day: Mon, 18h.')
        ->toContain('| Apollo | 30h | 60% |')
        ->toContain('| Hermes | 20h | 40% |');
});

test('the change since last week is green when hours went up, red when they went down and plain when flat', function (int $previousSeconds, string $expected, string $unexpected): void {
    $html = weeklySummaryHtml([new TeamSummaryRowDTO(1, 'Diego Rocha', 144000, 144000, previousSeconds: $previousSeconds)]);

    expect($html)->toContain($expected)->not->toContain($unexpected);
})->with([
    'up'   => [72000, 'class="change-up"', 'class="change-down"'],
    'down' => [288000, 'class="change-down"', 'class="change-up"'],
    'flat' => [144000, '0%', 'class="change-'],
]);
