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

    public function __construct(private readonly Lead $lead) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = (string) brand('name');
        $stop = self::stopUrl($this->lead);

        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $this->lead->name)) ?: 'colleague';

        $mail = app(EmailTemplates::class)->compose('lead_invitation', "You are invited to join {$brand}", [
            "Dear {$name},",
            "{$brand} is a new, free network for scholars in every field: students, teachers, researchers, editors and reviewers. We think you may be interested in joining.",
            'When you join and confirm your e-mail address, you get an academic profile with its own web address, a permanent '.id_label().', and a certificate of membership that you can download as a PDF.',
            'There are no fees, now or later. The certificate confirms your membership. It does not judge your qualifications or your work.',
        ], $name)
            ->action('Join free and download your certificate', URL::signedRoute('invitation.open', ['lead' => $this->lead->ulid]))
            ->line('You do not have an account, and we did not create one for you.')
            ->mailer(self::MAILER)
            ->replyTo((string) settings('contact.public_email'))
            ->withSymfonyMessage(function (Email $message) use ($stop): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$stop}>")->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });

        return $mail->view(['html' => 'leads::mail.letter', 'text' => 'leads::mail.letter-text'], [
            'address' => trim((string) preg_replace('/\s+/u', ' ', (string) settings('invitations.postal_address'))),
            'stopUrl' => $stop, 'whyUrl' => url('/privacy').'#people-we-may-invite',
        ]);
    }

    /** Works without the lead: the code is what goes into the list of people we never write to. */
    public static function stopUrl(Lead $lead): string
    {
        return URL::signedRoute('invitation.stop', ['lead' => $lead->ulid, 'code' => app(Suppressions::class)->hash($lead->email)]);
    }
}
