<?php

namespace Modules\Leads\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Modules\Leads\Models\Lead;
use Modules\Leads\Services\Suppressions;
use Modules\Notifications\Services\EmailTemplates;
use Symfony\Component\Mime\Email;

/** Uses its own mailer: services for account e-mails do not allow invitations. */
class LeadInvitation extends Notification
{
    public const MAILER = 'invitations';

    /** Ends the sentence "You get this e-mail because …" when staff gave no words of their own. */
    private const REASONS = [
        'asked' => 'you asked to hear from us',
        'contact' => 'you have been in contact with us before',
        'personal' => 'someone on our team knows you',
    ];

    public function __construct(private readonly Lead $lead) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = (string) brand('name');
        $reason = $this->lead->import?->reason ?: self::REASONS[$this->lead->import?->basis] ?? self::REASONS['contact'];
        $stop = self::stopUrl($this->lead);

        $mail = app(EmailTemplates::class)->compose('lead_invitation', "You are invited to join {$brand}", [
            "{$brand} is a free network for people who study, teach and do research.",
            'A free account gives you an academic profile, a permanent ID and a membership certificate that anyone can check. There are no fees.',
        ], $this->lead->name ?: 'colleague')
            ->action('Create a free account', URL::signedRoute('invitation.open', ['lead' => $this->lead->ulid]))
            ->line("You get this e-mail because {$reason}. You do not have an account, and we did not create one for you.")
            ->line(trim((string) preg_replace('/\s+/u', ' ', $brand.', '.settings('invitations.postal_address'))))
            ->mailer(self::MAILER)
            ->replyTo((string) settings('contact.public_email'))
            ->withSymfonyMessage(function (Email $message) use ($stop): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$stop}>")->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        // The template shows it as a link under the message.
        $mail->viewData = ['stopUrl' => $stop];

        return $mail;
    }

    /** Works without the lead: the code is what goes into the list of people we never write to. */
    public static function stopUrl(Lead $lead): string
    {
        return URL::signedRoute('invitation.stop', ['lead' => $lead->ulid, 'code' => app(Suppressions::class)->hash($lead->email)]);
    }
}
