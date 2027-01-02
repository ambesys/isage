<?php

namespace Modules\Platform\Pages;

/** The pages staff can edit, their fields and the text that each must contain. */
class PageCatalog
{
    /**
     * "version" is the number and date of a built-in policy text. Consents are stored with the
     * number, so change both whenever the text changes.
     *
     * @var array<string, array{title: string, required?: array<int, string>, legal?: bool, policy?: bool, version?: array{string, string}}>
     */
    public const PAGES = [
        'home' => ['title' => 'Home page'],
        'about' => ['title' => 'About'],
        'membership' => ['title' => 'Membership', 'required' => ['disclaimer']],
        'verification-policy' => ['title' => 'Verification policy', 'version' => ['1.1', '2026-12-31']],
        'independent-scholars' => ['title' => 'How independent scholars can verify'],
        'get-involved' => ['title' => 'Get involved'],
        'help' => ['title' => 'Help'],
        'leadership' => ['title' => 'Leadership'],
        'conflict-of-interest' => ['title' => 'Conflict of interest policy', 'required' => ['founder_interests'], 'legal' => true, 'version' => ['1.2', '2026-12-30']],
        'accessibility' => ['title' => 'Accessibility', 'version' => ['1.0', '2026-12-28']],
        'privacy' => ['title' => 'Privacy policy', 'required' => ['operator', 'contact_email', 'ai_training'], 'policy' => true, 'version' => ['2.1', '2027-01-01']],
        'terms' => ['title' => 'Terms of service', 'required' => ['operator', 'disclaimer', 'governing_law'], 'policy' => true, 'version' => ['1.3', '2026-12-31']],
        'cookies' => ['title' => 'Cookies', 'required' => ['cookie_choice'], 'version' => ['1.4', '2026-12-28']],
        'community-guidelines' => ['title' => 'Code of conduct and acceptable use', 'version' => ['1.1', '2026-12-31']],
        'reports-and-takedowns' => ['title' => 'Reports and takedowns', 'version' => ['1.1', '2026-12-31']],
    ];

    /** Plain-text parts of the home page: label, longest text and built-in text. */
    public const HOME = [
        'hero_label' => ['Line above the tagline', 60, 'Free academic membership'],
        'researchers' => ['Who can join: researchers', 250, 'Research scholars, doctoral and postdoctoral researchers, scientists and independent researchers.'],
        'educators' => ['Who can join: educators', 250, 'Professors, lecturers, teachers, faculty, supervisors, mentors and academic librarians.'],
        'institutions' => ['Who can join: organizations', 250, 'Universities, colleges, schools, research institutes, laboratories and academic societies.'],
        'journals' => ['Who can join: journals and publishers', 250, 'Academic journals and publishers, each treated equally, with no preferred or promoted publisher.'],
        'roles_note' => ['Note below "Who can join"', 250, 'One account can hold several roles. A professor can also be a supervisor, editor and peer reviewer.'],
        'verification' => ['Verification you can check', 800, 'Verification is evidence-based and specific to each claim. A badge shows exactly what was confirmed, such as an affiliation or a degree, how it was confirmed and when. One check never implies the rest of a profile is verified, and a detail without a check mark is what the member wrote.'],
        'never' => ['What we never do (one per line)', 1000, "Charge for profiles, member IDs, certificates or verification badges.\nSell impact factors, rankings or \"indexing\" to journals.\nShow invented statistics, metrics or testimonials.\nGive paying organizations or any publisher preferential visibility.\nPublish your e-mail, phone number, messages or verification documents."],
        'join_text' => ['Text beside the last "Join free"', 200, 'Free core membership, now and in the future.'],
    ];

    /** Meaning of each placeholder, shown to staff. */
    public const PLACEHOLDERS = [
        'brand' => 'Name of the site',
        'id_label' => 'Name of the member ID',
        'contact_email' => 'Public contact address',
        'formal_name' => 'Sentence with the formal name, if one is set',
        'operator' => 'Who runs the site and is responsible for the data, from the settings',
        'founder_businesses' => 'Names of the other businesses of the founder',
        'founder_interests' => 'Other businesses of the founder, from the settings',
        'governing_law' => 'Governing law and jurisdiction, from the settings',
        'disclaimer' => 'What membership does not mean (fixed wording)',
        'ai_training' => 'Our request to AI companies, according to the setting',
        'min_age' => 'Minimum age to register',
        'evidence_days' => 'Days until documents are deleted',
        'deletion_days' => 'Days to change your mind after asking for deletion',
        'work_email_months' => 'Months until a work e-mail check expires',
    ];

    /** Pictures, each on a line of its own. */
    public const BLOCKS = [
        'photo' => 'Wide picture of scholars and a campus',
        'sample_certificate' => 'Sample certificate with explanations',
        'how_checks_work' => 'The four steps of a check',
        'cookie_choice' => 'Accept or reject statistics cookies',
    ];

    public const DISCLAIMER = 'Membership confirms registration with this network. It does not independently certify academic qualifications, professional licensing, institutional accreditation or research quality.';

    /** @return array<string, string> the built-in text */
    public static function builtIn(string $page): array
    {
        if ($page === 'home') {
            return array_map(fn (array $field) => $field[2], self::HOME);
        }
        $parts = explode("\n===\n", (string) file_get_contents(dirname(__DIR__)."/resources/pages/{$page}.md"), 2);

        return ['facts' => count($parts) === 2 ? trim($parts[0]) : '', 'body' => trim($parts[count($parts) - 1])];
    }

    /** @return array<string, string> */
    public static function values(): array
    {
        $brand = (string) brand('name');
        $formal = (string) brand('formal_name');
        $founder = (string) settings('policy.founder_businesses');
        $operator = implode(', ', array_filter([(string) settings('policy.operator_name'), (string) settings('policy.operator_address')]));

        return [
            'brand' => $brand,
            'id_label' => id_label(),
            'contact_email' => (string) settings('contact.public_email'),
            'formal_name' => $formal === '' ? '' : "The formal name of {$brand} is {$formal}.",
            'operator' => $operator === ''
                ? "The legal entity that runs {$brand} is not named here yet. Until then, the public contact address below reaches the people responsible."
                : "{$brand} is operated by {$operator}, which is responsible for your data (the \"controller\").",
            'founder_businesses' => $founder ?: 'another business of the founder',
            'founder_interests' => $founder === ''
                ? 'This part is not complete yet. The founder\'s other businesses will be listed here before the public launch.'
                : "The founder of {$brand} also operates {$founder}.",
            'governing_law' => (string) settings('policy.governing_law') ?: 'to be confirmed',
            'disclaimer' => self::DISCLAIMER,
            'ai_training' => settings('seo.allow_ai_training')
                ? 'Companies that train AI models may collect the pages that search engines may list.'
                : 'We ask companies that train AI models not to collect any page. This relies on them respecting our request.',
            'min_age' => (string) settings('policy.min_age'),
            'evidence_days' => (string) settings('verification.evidence_retention_days'),
            'deletion_days' => (string) settings('privacy.deletion_cooling_off_days'),
            'work_email_months' => (string) settings('verification.work_email_valid_months'),
        ];
    }
}
