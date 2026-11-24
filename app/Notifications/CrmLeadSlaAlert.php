<?php

namespace App\Notifications;

use App\Models\Lead;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CrmLeadSlaAlert extends Notification
{
    public const TYPE_FIRST_RESPONSE_BREACHED = 'first_response_breached';

    public const TYPE_STALE = 'stale';

    public function __construct(
        public readonly Lead $lead,
        public readonly string $alertType,
        public readonly int $thresholdValue,
        public readonly int $elapsedValue,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $allowed = ['database', 'mail'];
        $eventKey = $this->eventKey();

        if ($notifiable instanceof User && app()->bound(NotificationDispatcher::class)) {
            $preferred = app(NotificationDispatcher::class)->channelsFor($notifiable, $eventKey);

            if ($preferred !== []) {
                $allowed = array_values(array_intersect($allowed, $preferred));
            }
        }

        return $allowed !== [] ? $allowed : ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $leadName = $this->lead->fullName() ?: $this->lead->number;
        $company = $this->lead->company_name ? " ({$this->lead->company_name})" : '';

        return (new MailMessage)
            ->subject($this->title())
            ->line("Lead: {$this->lead->number} — {$leadName}{$company}")
            ->line($this->message())
            ->action('Open lead', url($this->url()));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->eventKey(),
            'event_key' => $this->eventKey(),
            'title' => $this->title(),
            'message' => $this->message(),
            'lead_id' => $this->lead->id,
            'number' => $this->lead->number,
            'alert_type' => $this->alertType,
            'threshold' => $this->thresholdValue,
            'elapsed' => $this->elapsedValue,
            'url' => $this->url(),
        ];
    }

    private function eventKey(): string
    {
        return $this->alertType === self::TYPE_STALE
            ? 'crm.lead.stale'
            : 'crm.lead.first_response_breached';
    }

    private function title(): string
    {
        $leadName = $this->lead->fullName() ?: $this->lead->number;

        if ($this->alertType === self::TYPE_STALE) {
            return "Stale lead needs follow-up: {$leadName} ({$this->lead->number})";
        }

        return "Lead first-response SLA breached: {$leadName} ({$this->lead->number})";
    }

    private function message(): string
    {
        if ($this->alertType === self::TYPE_STALE) {
            return "No qualifying contact has been recorded for {$this->elapsedValue} day(s) (stale threshold: {$this->thresholdValue} days).";
        }

        return "This lead has been waiting {$this->elapsedValue} minute(s) without a qualifying first response (SLA target: {$this->thresholdValue} minutes).";
    }

    private function url(): string
    {
        return "/crm/leads/{$this->lead->id}";
    }
}
