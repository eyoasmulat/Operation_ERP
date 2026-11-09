<?php

namespace App\Notifications;

use App\Models\CrmSchoolChecklistItem;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CrmChecklistItemDue extends Notification
{
    public function __construct(
        public readonly CrmSchoolChecklistItem $item,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User) {
            $preferred = app(NotificationDispatcher::class)->channelsFor($notifiable, $this->eventKey());

            if ($preferred !== []) {
                return $preferred;
            }
        }

        return ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->line($this->item->school?->name ?? 'School checklist')
            ->line('Due: '.$this->item->due_date?->format('Y-m-d'))
            ->action('Open school', url('/crm/schools/'.$this->item->school_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->eventKey(),
            'event_key' => $this->eventKey(),
            'title' => $this->title(),
            'item_id' => $this->item->id,
            'school_id' => $this->item->school_id,
            'school_name' => $this->item->school?->name,
            'item_title' => $this->item->title,
            'due_date' => $this->item->due_date?->toDateString(),
            'url' => $this->url(),
        ];
    }

    private function eventKey(): string
    {
        return 'crm.checklist.due';
    }

    private function title(): string
    {
        return "School checklist due: {$this->item->title}";
    }

    private function url(): string
    {
        return '/crm/schools/'.$this->item->school_id;
    }
}
