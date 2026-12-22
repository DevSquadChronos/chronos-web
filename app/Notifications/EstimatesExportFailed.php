<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Enums\ReportTab;
use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class EstimatesExportFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Organization $organization) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reportsUrl = route('reports.index', [
            'organization' => $this->organization->slug,
            'tab'          => ReportTab::Estimates->value,
        ]);

        return new MailMessage()
            ->subject(__('Your estimates export failed'))
            ->line(__("We couldn't generate your estimates export. Please try again from the Reports page."))
            ->action(__('Open Reports'), $reportsUrl);
    }
}
