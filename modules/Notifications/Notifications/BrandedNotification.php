<?php

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Services\NotificationPreferences;

/**
 * Base class for every platform notification: queued, sent by e-mail and/or
 * stored in the in-app notification centre according to the member's
 * preferences, and always using the DB-configured brand (resolved when the
 * job runs, never hard-coded). Modules extend this for their own events.
 *
 * Content must never include evidence, internal staff notes or other members'
 * private data.
 */
abstract class BrandedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** Key from NotificationTypes::TYPES. */
    abstract public function type(): string;

    abstract public function title(): string;

    /** @return array<int, string> Lines of plain text. */
    abstract public function lines(): array;

    public function actionText(): ?string
    {
        return null;
    }

    public function actionUrl(): ?string
    {
        return null;
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        $preferences = app(NotificationPreferences::class);
        $id = (int) $notifiable->getKey();

        return array_values(array_filter([
            $preferences->wants($id, $this->type(), 'mail') ? 'mail' : null,
            $preferences->wants($id, $this->type(), 'in_app') ? 'database' : null,
        ]));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = (string) brand('name');
        $mail = (new MailMessage)
            ->subject($this->title().' · '.$brand)
            ->greeting($this->title())
            ->salutation('— '.$brand);

        foreach ($this->lines() as $line) {
            $mail->line($line);
        }

        if ($this->actionText() && $this->actionUrl()) {
            $mail->action($this->actionText(), $this->actionUrl());
        }

        return $mail;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->title(),
            'body' => implode(' ', $this->lines()),
            'url' => $this->actionUrl(),
        ];
    }
}
