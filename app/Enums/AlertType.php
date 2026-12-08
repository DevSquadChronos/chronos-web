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
            self::Hourly   => __('Hours on a task'),
            self::Estimate => __('Task estimate'),
            self::Idle     => __('Idle time'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Hourly   => __('Every time someone adds a set number of hours to one task.'),
            self::Estimate => __('When tracked time reaches a share of the task estimate.'),
            self::Idle     => __('When idle time passes a share of the time tracked today.'),
        };
    }

    public function defaultMessage(Language $language = Language::En): string
    {
        return match ($language) {
            Language::En => match ($this) {
                self::Hourly   => 'You have added {hours} to {task}. Check the description is still accurate.',
                self::Estimate => 'You have used {percent} of the {estimate} estimate for {task}.',
                self::Idle     => 'Your idle time today is {idle}. Pause the timer when you step away.',
            },
            Language::Pt => match ($this) {
                self::Hourly   => 'Você adicionou {hours} a {task}. Confirme se a descrição ainda está correta.',
                self::Estimate => 'Você usou {percent} da estimativa de {estimate} para {task}.',
                self::Idle     => 'Seu tempo ocioso hoje é {idle}. Pause o cronômetro quando se ausentar.',
            },
            Language::Es => match ($this) {
                self::Hourly   => 'Has añadido {hours} a {task}. Comprueba que la descripción sigue siendo correcta.',
                self::Estimate => 'Has usado el {percent} de la estimación de {estimate} para {task}.',
                self::Idle     => 'Tu tiempo inactivo hoy es {idle}. Pausa el temporizador cuando te ausentes.',
            },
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
