<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent synchronously so inbox/email work without a queue worker.
 * (Queued jobs were sitting unprocessed when QUEUE_CONNECTION=database.)
 */
class OperationalAlert extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<string>|null  $channels  When null, config defaults (and prefs) apply via dispatcher.
     */
    public function __construct(
        public readonly string $eventKey,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly array $meta = [],
        public readonly ?array $channels = null,
    ) {
        // If still inside a DB transaction, wait until it commits before writing notifications.
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels ?? ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'event_key' => $this->eventKey,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'meta' => $this->meta,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->body);

        if ($this->url !== null && $this->url !== '') {
            $mail->action('Open', url($this->url));
        }

        return $mail;
    }
}
