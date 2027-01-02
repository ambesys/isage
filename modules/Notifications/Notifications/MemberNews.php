<?php

namespace Modules\Notifications\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Modules\Identity\Models\User;
use Modules\Notifications\Services\News;
use Modules\Notifications\Support\NewsIssues;
use Symfony\Component\Mime\Email;

/** One issue of the news for members. By a service of its own, because the one for account e-mails does not allow news. */
class MemberNews extends BrandedNotification
{
    public const MAILER = 'news';

    public int $tries = 1; // rather one member without news than one with two

    /** @param  array{members: int, countries: int}  $numbers */
    public function __construct(public readonly string $issue, public readonly array $numbers)
    {
        parent::__construct();
    }

    public function type(): string
    {
        return 'news';
    }

    public function title(): string
    {
        return NewsIssues::ALL[$this->issue]['title'].' from '.brand('name');
    }

    public function lines(): array
    {
        return [NewsIssues::ALL[$this->issue]['notice']];
    }

    public function actionUrl(): string
    {
        return route('news.show', $this->issue);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $stop = self::stopUrl($notifiable);

        return (new MailMessage)->subject($this->title())->mailer(self::MAILER)->replyTo((string) settings('contact.public_email'))
            ->view(['html' => "notifications::news.{$this->issue}-mail", 'text' => "notifications::news.{$this->issue}-text"], [
                'name' => $notifiable instanceof User ? app(News::class)->firstName($notifiable) : 'colleague',
                'fullName' => $notifiable->name ?? '', 'memberId' => $notifiable instanceof User ? app(News::class)->memberId($notifiable) : null, 'issue' => $this->issue, 'numbers' => $this->numbers, 'stopUrl' => $stop,
                'address' => trim((string) preg_replace('/\s+/u', ' ', (string) settings('invitations.postal_address'))),
            ])
            ->withSymfonyMessage(function (Email $message) use ($stop): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$stop}>")->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    public static function stopUrl(object $notifiable): string
    {
        return $notifiable instanceof User ? URL::signedRoute('news.stop', ['user' => $notifiable->ulid]) : url('/app/settings/notifications');
    }
}
