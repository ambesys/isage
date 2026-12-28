<?php

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\Platform\Pages\PageTexts;

/**
 * What still has to be done before the public launch, as far as the application
 * can see it. The list at the end is for the owner to confirm: nothing here can
 * know whether a lawyer has read the terms.
 */
class LaunchReadiness
{
    /** Cloudflare's public test keys start like this. They let everyone through. */
    private const TURNSTILE_TEST_KEY = '/^[123]x0{10}/';

    public const OWNER_CONFIRMS = [
        'The conflict of interest page names the company that operates the site, and its other businesses.',
        'The privacy policy still matches what the site and its providers do.',
        'Open and click tracking is off at the e-mail provider (confirmed by the owner on 2026-12-28).',
        'The name and the logo have had a trademark check.',
        'Everyone on the Leadership page has agreed in writing.',
        'The code on GitHub was made private, and the checks and a deploy still worked afterwards.',
        'Reports and moderation, account deletion and data export work on the public site (all checked in development on 2026-12-27).',
        'Every ID and certificate code from the test site was reserved before the first account was made.',
        'The security review was repeated for everything added after 2026-12-27, before the site opened.',
        'The public server has passed a load test at a quiet time.',
        'Privacy, Terms, Help, Contact and Accessibility open from every signed-in page.',
        'An encrypted copy of the site is downloaded to the owner\'s computer every week, and one has been restored as a test.',
        'E-mails from the public site pass SPF, DKIM and DMARC, and arrive in Gmail and Outlook inboxes.',
        'The virus scanner refused a harmless test file, and let a normal document through.',
        'The bot check works on the sign-up and contact forms.',
        'A service outside the server checks the site every few minutes and sends the owner an e-mail when it is down.',
        'The server has had its updates and enough disk space of its own.',
        'The old test address leads to the public site.',
        'A few real people have tried the site.',
    ];

    /** The owner decided on 2026-12-28 to launch before this. */
    public const AFTER_LAUNCH = [
        'Every week: the encrypted copy is still downloaded to the owner\'s computer.',
        'High priority: encrypted backups go to storage outside the server every night, and one has been restored. Then the privacy policy must name that storage.',
        'A lawyer has read the terms, the privacy policy, the cookie page, the code of conduct, the reports and takedowns page and the conflict of interest policy.',
        'The data processing agreements with the companies that handle data are signed and filed.',
        'A lawyer has considered registering the name of the site as an assumed name (DBA) of the company that operates it.',
        'If the site is offered to people in the US: a contact for copyright notices is registered with the US Copyright Office.',
    ];

    public function __construct(private readonly PageTexts $pages) {}

    /** @return array<int, array{label: string, ok: bool, todo: string, url: ?string}> */
    public function checks(): array
    {
        $settings = '/admin/settings';
        $email = (string) settings('contact.public_email');
        $admins = User::role('super_admin')->where('status', 'active')->whereNotNull('two_factor_confirmed_at')->count();

        return [
            $this->check('Formal name', filled(settings('brand.formal_name')), 'Enter the formal name for the footer and the legal pages.', $settings),
            $this->check('Legal entity', filled(settings('policy.operator_name')) && filled(settings('policy.operator_address')), 'Enter the company that operates the site, with its business address. The privacy policy and the terms name it.', $settings),
            $this->check('Governing law', filled(settings('policy.governing_law')), 'Enter the governing law / jurisdiction. Until then the terms say "to be confirmed".', $settings),
            $this->check('Public contact e-mail', $email !== '' && ! Str::endsWith($email, ['.invalid', '.test', '.example']), 'Enter an address that somebody reads.', $settings),
            $this->check('Name on certificates', filled(settings('membership.signer_name')), 'Enter a person or an office, such as a membership office, who issues the certificates.', $settings),
            $this->check('Leadership page', ! $this->says('leadership', 'are not published yet'), 'Publish the names and roles.', '/admin/pages/leadership'),
            $this->check('Conflict of interest page', ! $this->says('conflict-of-interest', 'is not complete yet'), 'Publish the interests of the owner and the people who run the network.', '/admin/pages/conflict-of-interest'),
            $this->check('Second Super Administrator', $admins >= 2, 'Give a second person this role, with two-step sign-in. One lost phone must not lock everybody out.', '/admin/members'),
            $this->check('E-mail sending', config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password')), 'Set up the mail service on the server.'),
            $this->check('Bot check', $this->turnstileIsReal(), 'Use real Turnstile keys on the server, and switch it on in the settings.', $settings),
            $this->check('Virus scanner', filled(config('services.clamav.address')), 'Install the scanner on the server.'),
            $this->check('Institution list', DB::table('ror_records')->exists(), 'Import the ROR list on the server.'),
            $this->check('Journal list', DB::table('crossref_journals')->exists(), 'Import the journal list on the server.'),
            $this->check('Public site', app()->isProduction() && ! config('app.debug') && str_starts_with((string) config('app.url'), 'https://'), 'This is still the test site. It becomes the public site on launch day.'),
            $this->check('No test accounts', User::query()->where('is_demo', true)->doesntExist(), 'Test accounts must not be on the public site.', '/admin/members'),
        ];
    }

    /** @return array<int, array{label: string, on: bool}> to switch on last */
    public function switches(): array
    {
        return [
            ['label' => 'New people can create an account', 'on' => (bool) settings('registration.open')],
            ['label' => 'Search engines may show the site', 'on' => (bool) settings('seo.allow_indexing')],
        ];
    }

    private function says(string $page, string $unfinished): bool
    {
        return str_contains(implode("\n", $this->pages->content($page)), $unfinished);
    }

    private function turnstileIsReal(): bool
    {
        $keys = [(string) config('services.turnstile.site_key'), (string) config('services.turnstile.secret')];

        return (bool) settings('features.turnstile') && ! in_array('', $keys, true) && preg_grep(self::TURNSTILE_TEST_KEY, $keys) === [];
    }

    /** @return array{label: string, ok: bool, todo: string, url: ?string} */
    private function check(string $label, bool $ok, string $todo, ?string $url = null): array
    {
        return ['label' => $label, 'ok' => $ok, 'todo' => $todo, 'url' => $url];
    }
}
