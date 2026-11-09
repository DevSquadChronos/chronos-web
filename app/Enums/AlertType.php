<?php

declare(strict_types = 1);

namespace App\Enums;

enum AlertType: string
{
    case Hourly   = 'hourly';
    case Estimate = 'estimate';
    case Idle     = 'idle';

    public function label(): string
    {
        return match ($this) {
            self::Hourly   => 'Hours on a task',
            self::Estimate => 'Task estimate',
            self::Idle     => 'Idle time',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Hourly   => 'Every time someone adds a set number of hours to one task.',
            self::Estimate => 'When tracked time reaches a share of the task estimate.',
            self::Idle     => 'When idle time passes a share of the time tracked today.',
        };
    }

    public function defaultMessage(): string
    {
        return match ($this) {
            self::Hourly   => 'You have added {hours} to {task}. Check the description is still accurate.',
            self::Estimate => 'You have used {percent} of the {estimate} estimate for {task}.',
            self::Idle     => 'Your idle time today is {idle}. Pause the timer when you step away.',
        };
    }

    /**
     * The placeholders the message can use, in the order they are offered.
     *
     * @return array<int, string>
     */
    public function variables(): array
    {
        return match ($this) {
            self::Hourly   => ['{member}', '{task}', '{project}', '{hours}'],
            self::Estimate => ['{member}', '{task}', '{project}', '{percent}', '{estimate}', '{tracked}'],
            self::Idle     => ['{member}', '{idle}', '{tracked}'],
        };
    }
}
