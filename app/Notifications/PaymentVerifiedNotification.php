<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PaymentVerifiedNotification extends Notification
{
    public function __construct(
        protected string $amount,
        protected string $invoiceNumber,
        protected string $receiptNumber,
        protected ?string $url,
        protected int $schoolId,
        protected int $paymentId,
        protected int $invoiceId,
        protected string $dedupeKey,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Payment verified',
            'body' => "Payment of {$this->amount} ETB for invoice {$this->invoiceNumber} was verified. Receipt: {$this->receiptNumber}.",
            'category' => 'finance',
            'url' => $this->url,
            'school_id' => $this->schoolId,
            'payment_id' => $this->paymentId,
            'invoice_id' => $this->invoiceId,
            'dedupe_key' => $this->dedupeKey,
        ];
    }
}
