<?php

declare(strict_types = 1);

use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\TeamSummaryFlag;
use App\Models\User;
use App\Notifications\WeeklyTeamSummary;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** @param list<TeamSummaryRowDTO> $rows */
function weeklySummaryMail(array $rows, string $role = DefaultOrganizationRoles::ADMIN): WeeklyTeamSummary
{
    return new WeeklyTeamSummary(
        organizationId: 1,
        recipientId: 7,
        weekStart: '2026-11-16',
        organizationName: 'DevSquad',
        reportsUrl: 'https://chronos.test/devsquad/reports?period=range&start=2026-11-16&end=2026-11-22&tab=overview',
        role: $role,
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
        ->toContain('DevSquad last week')
        ->not->toContain('Your projects last week')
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

    expect($mail->subject)->toBe('DevSquad last week')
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

test('the overview shows people, the change since last week, manual share and where tracked time went', function (): void {
    $mail = weeklySummaryMail([
        new TeamSummaryRowDTO(1, 'Ana Souza', 36000, 144000, [TeamSummaryFlag::BelowTarget], manualSeconds: 7200, previousSeconds: 54000, idleSeconds: 3600, meetingSeconds: 7200),
        new TeamSummaryRowDTO(2, 'Diego Rocha', 144000, 144000, previousSeconds: 108000, idleSeconds: 7200, meetingSeconds: 14400),
    ])->toMail(User::factory()->make());

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toMatch('/People\s+2\s+1 on track · 1 need attention/u')
        ->toMatch('/Vs previous week\s+▲\x{FE0E}? 11%\s+50h · 45h the week before/u')
        ->toMatch('/Manual time\s+4%\s+2h added by hand/u')
        ->toContain('Focused work · 39h')
        ->toContain('Meetings · 6h')
        ->toContain('Added by hand · 2h')
        ->toContain('Idle · 3h')
        ->toContain('Out of 50h tracked.')
        ->not->toContain('Hours tracked')
        ->not->toContain('Hours by day')
        ->not->toContain('Top projects');
});

test('the change since last week is green when hours went up, red when they went down and plain when flat', function (int $previousSeconds, string $expected, string $unexpected): void {
    $html = weeklySummaryHtml([new TeamSummaryRowDTO(1, 'Diego Rocha', 144000, 144000, previousSeconds: $previousSeconds)]);

    expect($html)->toContain($expected)->not->toContain($unexpected);
})->with([
    'up'   => [72000, 'class="change-up"', 'class="change-down"'],
    'down' => [288000, 'class="change-down"', 'class="change-up"'],
    'flat' => [144000, '0%', 'class="change-'],
]);

test('a manager\'s email is titled after their projects, with the organization under it', function (): void {
    $mail = weeklySummaryMail([new TeamSummaryRowDTO(1, 'Ana Souza', 3600, 144000, [TeamSummaryFlag::BelowTarget])], DefaultOrganizationRoles::MANAGER)
        ->toMail(User::factory()->make());
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Your projects last week: 1 person needs attention')
        ->and($html)->toContain('Your projects last week')
        ->not->toContain('DevSquad last week')
        ->toMatch('/DevSquad\s+·\s+Mon, Nov 16 – Sun, Nov 22/u')
        ->toMatch('#because you(\'|&\#0?39;)re a project manager of DevSquad#');
});

test('a name with a pipe stays in its own cell and keeps its flags', function (): void {
    $html = weeklySummaryHtml([
        new TeamSummaryRowDTO(1, 'Ana | QA', 3600, 144000, [TeamSummaryFlag::NoTracking, TeamSummaryFlag::BelowTarget]),
    ]);

    $dom = new DOMDocument();
    @$dom->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
    $row = collect(iterator_to_array($dom->getElementsByTagName('tr')))
        ->map(fn(DOMElement $tr) => array_values(array_map(fn(DOMNode $cell) => trim($cell->textContent), array_filter(iterator_to_array($tr->childNodes), fn(DOMNode $node) => $node->nodeName === 'td'))))
        ->first(fn(array $cells) => count($cells) === 4 && str_starts_with($cells[0], 'Ana'));

    expect($row)->toBe(['Ana | QA', '1h', '40h', 'No tracking · Below target']);
});

test('time counted as both added by hand and idle never pushes the split past 100%', function (): void {
    $mail = weeklySummaryMail([
        new TeamSummaryRowDTO(1, 'Ana Souza', 7200, 144000, [TeamSummaryFlag::BelowTarget], manualSeconds: 7200, idleSeconds: 2880),
    ])->toMail(User::factory()->make());

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('Focused work · 0h')
        ->toContain('Idle · 0h')
        ->toMatch('/Added by hand · 2h\s+100%/u');
});

test('a delivery that fails in the queue releases the week and logs the organization and recipient', function (): void {
    Cache::put(WeeklyTeamSummary::claimKey(1, 7, '2026-11-16'), true, now()->addDays(8));
    Log::spy();

    weeklySummaryMail([])->failed(new RuntimeException('Mail server unavailable'));

    expect(Cache::has(WeeklyTeamSummary::claimKey(1, 7, '2026-11-16')))->toBeFalse();

    Log::shouldHaveReceived('error')
        ->withArgs(fn(string $message, array $context) => $message === 'team-summaries:send failed for recipient'
            && $context['organization_id'] === 1
            && $context['user_id'] === 7)
        ->once();
});

test('the week is labelled in the language of the person reading it', function (): void {
    app()->setLocale('en');

    expect(weeklySummaryMail([])->weekLabel())->toBe('Mon, Nov 16 – Sun, Nov 22');

    app()->setLocale('pt');

    expect(weeklySummaryMail([])->weekLabel())->toBe('seg, nov 16 – dom, nov 22');
});
