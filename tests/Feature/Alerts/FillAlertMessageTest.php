<?php

declare(strict_types = 1);

use App\Actions\Alerts\FillAlertMessage;
use App\Models\Alert;

function filledMessage(string $message, array $context): string
{
    return app(FillAlertMessage::class)->handle(new Alert(['message' => $message]), $context);
}

test('fills the hours-on-task message with task name and compact hours', function () {
    expect(filledMessage('You have added {hours} to {task}. Keep it accurate.', [
        'task'  => 'Design system audit',
        'hours' => 7200,
    ]))->toBe('You have added 2h to Design system audit. Keep it accurate.');
});

test('renders sub-hour and mixed durations compactly', function () {
    expect(filledMessage('{hours}', ['hours' => 1800]))->toBe('30m');
    expect(filledMessage('{hours}', ['hours' => 5400]))->toBe('1h30');
    expect(filledMessage('{idle}', ['idle' => 3180]))->toBe('53m');
    expect(filledMessage('{tracked}', ['tracked' => 28800]))->toBe('8h');
});

test('fills the estimate message with an integer percentage and durations', function () {
    expect(filledMessage('You have used {percent} of the {estimate} estimate for {task}.', [
        'task'     => 'API cleanup',
        'percent'  => 80,
        'estimate' => 36000,
        'tracked'  => 28800,
    ]))->toBe('You have used 80% of the 10h estimate for API cleanup.')
        ->and(filledMessage('{estimate}', ['estimate' => 36000]))->toBe('10h');
});

test('fills the idle message with member, idle and tracked', function () {
    expect(filledMessage('{member} is {idle} idle out of {tracked} today.', [
        'member'  => 'Emily',
        'idle'    => 3000,
        'tracked' => 14400,
    ]))->toBe('Emily is 50m idle out of 4h today.');
});

test('leaves placeholders with no matching context untouched', function () {
    expect(filledMessage('for {task} and {project}', ['task' => 'X']))->toBe('for X and {project}');
});
