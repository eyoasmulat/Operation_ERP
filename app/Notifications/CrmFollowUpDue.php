<?php

namespace App\Notifications;

use App\Models\Activity;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CrmFollowUpDue extends Notification
{
    public function __construct(
        public readonly Activity $activity,
        public readonly bool $escalation = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $allowed = array_values((array) config('crm.reminders.channels', ['database']));
        $eventKey = $this->eventKey();

        if ($notifiable instanceof User) {
            $preferred = app(NotificationDispatcher::class)->channelsFor($notifiable, $eventKey);

            if ($preferred !== []) {
                $allowed = array_values(array_intersect($allowed, $preferred));
            }
        }

        return $allowed !== [] ? $allowed : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->activity->subject)
            ->line('Due: '.$this->activity->due_at?->format('Y-m-d H:i'))
            ->action('Open record', url($this->url()));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->eventKey(),
            'event_key' => $this->eventKey(),
            'title' => $this->title(),
            'activity_id' => $this->activity->id,
            'number' => $this->activity->number,
            'subject' => $this->activity->subject,
            'due_at' => $this->activity->due_at?->toIso8601String(),
            'url' => $this->url(),
        ];
    }

    private function eventKey(): string
    {
        return $this->escalation ? 'crm.follow_up.escalated' : 'crm.follow_up.due';
    }

    private function title(): string
    {
        return $this->escalation
            ? "Overdue follow-up needs attention: {$this->activity->subject}"
            : "Follow-up due: {$this->activity->subject}";
    }

    private function url(): string
    {
        $segment = match ($this->activity->related_type->value) {
            'lead' => 'leads',
            'contact' => 'contacts',
            'organization' => 'organizations',
            'customer' => 'customers',
            'opportunity' => 'opportunities',
            default => 'activities',
        };

        return "/crm/{$segment}/{$this->activity->related_id}";
    }
}
