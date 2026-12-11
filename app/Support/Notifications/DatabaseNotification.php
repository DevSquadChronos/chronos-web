<?php

declare(strict_types = 1);

namespace App\Support\Notifications;

class DatabaseNotification
{
    public ?string $color = null;

    public ?string $title = null;

    /** @var array<string, string> */
    public array $details = [];

    /** @var array{action: string, path: string}|array{} */
    public array $actionButton = [];

    public function success(): self
    {
        return $this->color('border-green-600');
    }

    public function danger(): self
    {
        return $this->color('border-red-600');
    }

    public function info(): self
    {
        return $this->color('border-sky-800');
    }

    public function warning(): self
    {
        return $this->color('border-yellow-600');
    }

    /**
     * @param  string  $color  Use Tailwind CSS Border Classes
     */
    public function color(string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /** @param array<string, string> $details */
    public function details(array $details): self
    {
        $this->details = $details;

        return $this;
    }

    public function actionButton(string $buttonText, string $route): self
    {
        $this->actionButton = [
            'action' => $buttonText,
            'path'   => $route,
        ];

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $return = [];

        if (filled($this->color)) {
            $return['color'] = $this->color;
        }

        if (filled($this->title)) {
            $return['title'] = $this->title;
        }

        if (filled($this->details)) {
            $return['details'] = $this->details;
        }

        if (filled($this->actionButton)) {
            $return['route'] = $this->actionButton;
        }

        return $return;
    }
}
