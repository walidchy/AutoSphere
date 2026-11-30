<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CustomerUpdateMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $type, private array $change) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $links = ['booking' => 'bookings/', 'sale' => 'sales', 'support' => 'support/'];
        $section = $this->change['section'];
        $path = $links[$section].($section === 'sale' ? '' : $this->change['id']);
        return (new MailMessage())
            ->subject(trans('autosphere.update_subject'))
            ->line(trans('autosphere.updates.'.$this->type))
            ->action(trans('autosphere.open_account'), rtrim(config('card.frontend_url'), '/').'/account/'.$path);
    }
}
