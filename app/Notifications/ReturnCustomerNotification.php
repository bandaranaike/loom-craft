<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\Fulfillment\ReturnLabelDataBuilder;
use App\Services\Fulfillment\ShipmentLabelPdfGenerator;
use App\Support\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReturnCustomerNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order, public readonly OrderReturn $orderReturn, public readonly string $event) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $siteName = (string) (Site::current()['display_name'] ?? 'Marketplace');
        $returnNumber = $this->orderReturn->return_number ?? sprintf('Return #%d', $this->orderReturn->id);
        $message = match ($this->event) {
            'submitted' => 'Your return request has been submitted for admin review.',
            'approved' => 'Your return request was approved. Use the attached label and return the package as instructed.',
            'rejected' => 'Your return request was not approved. Please contact support if you need clarification.',
            'inspected' => 'Your returned item has been inspected and we will proceed with the agreed resolution.',
            'refund_completed' => 'Your refund has been completed. The refund reference is recorded in your order details.',
            'replacement_completed' => 'Your replacement order has been created and will proceed through fulfillment.',
            'cancelled' => 'Your return request has been cancelled.',
            default => 'Your return request status has been updated.',
        };

        $mail = (new MailMessage)
            ->subject("{$siteName} return update: {$returnNumber}")
            ->greeting("Hello from {$siteName}")
            ->line($message)
            ->line("Return number: {$returnNumber}")
            ->action('View order', route('orders.show', ['order' => $this->order->public_id]))
            ->line('Please keep this message for your records.');

        if ($this->event === 'approved') {
            $label = app(ReturnLabelDataBuilder::class)->build($this->order, $this->orderReturn);
            $pdf = app(ShipmentLabelPdfGenerator::class)->generate($label, 'fulfillment.return-label');
            $mail->attachData($pdf, "{$returnNumber}-return-label.pdf", ['mime' => 'application/pdf']);
        }

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        return ['order_id' => $this->order->id, 'return_id' => $this->orderReturn->id, 'event' => $this->event];
    }
}
