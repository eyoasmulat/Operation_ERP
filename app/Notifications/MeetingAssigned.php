<?php

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingAssigned extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Meeting $meeting,
        public readonly User $actor,
        public readonly bool $isUpdate = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User) {
            $preferred = app(NotificationDispatcher::class)->channelsFor($notifiable, $this->eventKey());

            if ($preferred !== []) {
                return $preferred;
            }

            return ['database', 'mail'];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $timezone = config('app.timezone', 'UTC');
        $startsAt = $this->meeting->starts_at?->timezone($timezone)->format('l, F j, Y \a\t g:i A');
        $endsAt = $this->meeting->ends_at?->timezone($timezone)->format('g:i A');
        $timeStr = $endsAt ? "{$startsAt} – {$endsAt}" : ($startsAt ?? 'TBD');

        $subject = $this->isUpdate
            ? "Meeting Updated: {$this->meeting->title}"
            : "Meeting Invitation: {$this->meeting->title}";

        $name = property_exists($notifiable, 'name') || isset($notifiable->name) ? (string) $notifiable->name : 'there';

        $intro = $this->isUpdate
            ? "The details for the meeting **{$this->meeting->title}** have been updated by {$this->actor->name}."
            : "You have been assigned to the meeting **{$this->meeting->title}** by {$this->actor->name}.";

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$name},")
            ->line($intro)
            ->line("**Date & Time:** {$timeStr}");

        if (filled($this->meeting->location)) {
            $mail->line("**Location:** {$this->meeting->location}");
        }

        if ($this->meeting->organizer) {
            $mail->line("**Lead Organizer:** {$this->meeting->organizer->name}");
        }

        if ($this->meeting->project) {
            $mail->line("**Project:** {$this->meeting->project->name}");
        } elseif ($this->meeting->organizationalUnit) {
            $mail->line("**Department / Unit:** {$this->meeting->organizationalUnit->name}");
        }

        if (filled($this->meeting->description)) {
            $mail->line("**Description:** {$this->meeting->description}");
        }

        if (filled($this->meeting->agenda)) {
            $mail->line("**Agenda:**\n{$this->meeting->agenda}");
        }

        $mail->action('View Meeting Details', url($this->url()));

        return $mail;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $timezone = config('app.timezone', 'UTC');
        $timeStr = $this->meeting->starts_at?->timezone($timezone)->format('M j, Y g:i A');

        return [
            'kind' => $this->eventKey(),
            'event_key' => $this->eventKey(),
            'title' => $this->isUpdate ? "Meeting Updated: {$this->meeting->title}" : "Meeting Invitation: {$this->meeting->title}",
            'body' => $this->isUpdate
                ? "The meeting “{$this->meeting->title}” was updated ({$timeStr})."
                : "You were assigned to “{$this->meeting->title}” scheduled for {$timeStr}.",
            'url' => $this->url(),
            'meeting_id' => $this->meeting->id,
            'meeting_number' => $this->meeting->meeting_number,
            'starts_at' => $this->meeting->starts_at?->toIso8601String(),
        ];
    }

    private function eventKey(): string
    {
        return $this->isUpdate ? 'meeting.updated' : 'meeting.assigned';
    }

    private function url(): string
    {
        return '/meetings/'.$this->meeting->id;
    }
}
