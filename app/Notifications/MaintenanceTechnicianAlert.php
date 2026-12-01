<?php

namespace App\Notifications;

use App\Models\InventoryMaintenance;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email sent to an external maintenance technician named on a work request. */
class MaintenanceTechnicianAlert extends Notification
{
    use Queueable;

    public function __construct(
        public readonly InventoryMaintenance $maintenance,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'event_key' => 'inventory.maintenance.requested',
            'maintenance_id' => $this->maintenance->getKey(),
            'maintenance_no' => $this->maintenance->maintenance_no,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.$this->maintenance->technician.',')
            ->line($this->body)
            ->line('Reference: '.$this->maintenance->maintenance_no);

        if ($this->url !== null && $this->url !== '') {
            $mail->action('Open maintenance record', url($this->url));
        }

        return $mail;
    }
}
