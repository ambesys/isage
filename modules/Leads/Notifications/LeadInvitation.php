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

        $mail = app(EmailTemplates::class)->compose('lead_invitation', "You are invited to join {$brand}", [
            'Dear '.($this->lead->name ?: 'colleague').',',
            "{$brand} is a new, free network for scholars in every field: students, teachers, researchers, editors and reviewers. We think you may be interested in joining.",
            'When you join and confirm your e-mail address, you get:',
        ], $this->lead->name ?: 'colleague')
            ->action('Join free and download your certificate', URL::signedRoute('invitation.open', ['lead' => $this->lead->ulid]))
            ->line('You do not have an account, and we did not create one for you.')
            ->line(trim((string) preg_replace('/\s+/u', ' ', $brand.', '.settings('invitations.postal_address'))))
            ->mailer(self::MAILER)
            ->replyTo((string) settings('contact.public_email'))
            ->withSymfonyMessage(function (Email $message) use ($stop): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$stop}>")->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        // The template shows the picture, the list with icons, and the links under the message.
        $mail->viewData = [
            'banner' => asset('images/mail/scholars.png'),
            'perks' => [
                ['profile', 'An academic profile', 'It has its own web address. You decide who sees each part of it.'],
                ['id', 'A permanent '.id_label(), 'It stays the same when you change your job or your e-mail address.'],
                ['certificate', 'A certificate of membership', 'Download it as a PDF. It has a QR code, so that anyone can check it.'],
            ],
            'perksNote' => 'There are no fees, now or later. The certificate confirms your membership. It does not judge your qualifications or your work.',
            'stopUrl' => $stop, 'whyUrl' => url('/privacy').'#people-we-may-invite',
        ];

        return $mail;
    }

    /** Works without the lead: the code is what goes into the list of people we never write to. */
    public static function stopUrl(Lead $lead): string
    {
        return URL::signedRoute('invitation.stop', ['lead' => $lead->ulid, 'code' => app(Suppressions::class)->hash($lead->email)]);
    }
}
