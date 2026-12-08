<?php

declare(strict_types = 1);

use App\Actions\Alerts\FillAlertMessage;
use App\Models\Alert;

function filledMessage(string $message, array $context): string
{
    return app(FillAlertMessage::class)->handle(new Alert(['message' => $message]), $context);
}

test('fills the hours-on-task message with task name and compact hours', function (): void {
    expect(filledMessage('You have added {hours} to {task}. Keep it accurate.', [
        'task'  => 'Design system audit',
        'hours' => 7200,
    ]))->toBe('You have added 2h to Design system audit. Keep it accurate.');
});

test('renders sub-hour and mixed durations compactly', function (): void {
    expect(filledMessage('{hours}', ['hours' => 1800]))->toBe('30m')
        ->and(filledMessage('{hours}', ['hours' => 5400]))->toBe('1h30')
        ->and(filledMessage('{tracked}', ['tracked' => 28800]))->toBe('8h');
});

test('fills the estimate message with an integer percentage and durations', function (): void {
    expect(filledMessage('You have used {percent} of the {estimate} estimate for {task}.', [
        'task'     => 'API cleanup',
        'percent'  => 80,
        'estimate' => 36000,
        'tracked'  => 28800,
    ]))->toBe('You have used 80% of the 10h estimate for API cleanup.')
        ->and(filledMessage('{estimate}', ['estimate' => 36000]))->toBe('10h');
});

test('fills the idle message with member, idle percentage and tracked', function (): void {
    expect(filledMessage('{member} is {idle} idle out of {tracked} today.', [
        'member'  => 'Emily',
        'idle'    => 21,
        'tracked' => 14400,
    ]))->toBe('Emily is 21% idle out of 4h today.');
});

test('leaves placeholders with no matching context untouched', function (): void {
    expect(filledMessage('for {task} and {project}', ['task' => 'X']))->toBe('for X and {project}');
});

test('fills the variant for the language and keeps English as the default', function (): void {
    $alert = new Alert([
        'message'              => 'You added {hours} to {task}.',
        'message_translations' => ['pt' => 'Você registrou {hours} em {task}.'],
    ]);

    $context = ['hours' => 5400, 'task' => 'API'];

    expect(app(FillAlertMessage::class)->handle($alert, $context, App\Enums\Language::Pt))->toBe('Você registrou 1h30 em API.')
        ->and(app(FillAlertMessage::class)->handle($alert, $context))->toBe('You added 1h30 to API.');
});
