<?php

namespace App\Notifications;

use App\Support\Site;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReturnAccessLinkNotification extends Notification
{
    public function __construct(
        public readonly string $orderNumber,
        public readonly string $actionUrl,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $siteName = (string) (Site::current()['display_name'] ?? 'LoomCraft');

        return (new MailMessage)
            ->subject("Your {$siteName} secure return request link")
            ->greeting("Hello from {$siteName}")
            ->line('We received a request to start a return for order '.$this->orderNumber.'.')
            ->line('This secure link expires in 24 hours and can be used once. If you did not request it, you can ignore this email.')
            ->action('Open return request', $this->actionUrl)
            ->line("We are sorry that your {$siteName} order may not have arrived as expected.");
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['order_number' => $this->orderNumber, 'action_url' => $this->actionUrl];
    }
}
