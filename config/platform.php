<?php

/*
|--------------------------------------------------------------------------
| Platform setting definitions
|--------------------------------------------------------------------------
|
| This file DEFINES which platform settings exist, their type, and the
| placeholder value used until an administrator sets a real one. The live
| values are stored in the `platform_settings` table and edited in
| Admin → Settings. Code must read values through settings()/brand(),
| never from this file directly.
|
| This is the ONLY file allowed to contain placeholder brand strings
| (enforced by tests/Arch/BrandLiteralsTest.php).
|
| Placeholder e-mail addresses use the reserved ".invalid" TLD (RFC 2606)
| so a placeholder can never deliver real mail.
|
| Types: string, text, bool, int, email, url, color
| public = true → safe to expose to the browser (Inertia shared props).
| optional = true → may be left blank.
|
*/

return [

    // Copy of the brand name for the 500 and 503 pages, which cannot use the database.
    'offline_brand_file' => storage_path('framework/brand-name.txt'),

    // Server checks (server:check and the admin dashboard). In the container, "/" is the server's own disk.
    'server' => [
        'disks' => ['Site disk' => storage_path(), 'Server disk' => '/'],
        'disk_alert_percent' => 80,
        // The owner agreed on 2026-12-28 to add the planned 50 GB volume when either disk reaches this.
        'volume_from_percent' => ['Site disk' => 70, 'Server disk' => 85],
        // Turn on once the server's backup script runs. The script runs nightly and writes the times below.
        'backups_expected' => (bool) env('BACKUPS_EXPECTED', false),
        'backup_status_path' => storage_path('app/backup-status'),
        'backup_max_hours' => ['database' => 26, 'files' => 26],
    ],

    // Built-in brand images (in public/), used until others are uploaded in Admin → Settings & branding.
    'brand_files' => [
        'logo_light' => 'brand/symbol.svg',
        'logo_dark' => 'brand/symbol-white.svg',
        'mark' => 'brand/mark.png',
        'favicon' => 'brand/favicon.svg',
        'og_default' => 'brand/share.png',
        'certificate_seal' => 'brand/seal.svg',
    ],

    'settings' => [
        // Brand identity
        'brand.name' => ['type' => 'string', 'default' => 'Academic Network (Placeholder)', 'public' => true, 'label' => 'Platform name'],
        'brand.short_name' => ['type' => 'string', 'default' => 'ACNET', 'public' => true, 'label' => 'Short name'],
        'brand.tagline' => ['type' => 'string', 'default' => 'An independent international academic network', 'public' => true, 'label' => 'Tagline'],
        'brand.description' => ['type' => 'text', 'default' => 'A free academic identity, membership and discovery network for researchers, educators and academic organizations worldwide.', 'public' => true, 'label' => 'Default description'],
        'brand.primary_color' => ['type' => 'color', 'default' => '#18284A', 'public' => true, 'label' => 'Primary colour (headings, top bar, footer, main buttons)', 'min_contrast_on_white' => 4.5],
        'brand.secondary_color' => ['type' => 'color', 'default' => '#4F6F5B', 'public' => true, 'label' => 'Secondary colour (other buttons, links under the pointer)', 'min_contrast_on_white' => 4.5],
        'brand.accent_color' => ['type' => 'color', 'default' => '#B8954A', 'public' => true, 'label' => 'Accent colour (thin lines and highlights, never text)'],
        'brand.formal_name' => ['type' => 'string', 'default' => '', 'public' => true, 'optional' => true, 'label' => 'Formal name (footer, About page and legal pages; blank = hidden)'],
        'brand.footer_text' => ['type' => 'text', 'default' => '', 'public' => true, 'optional' => true, 'max_length' => 500, 'label' => 'Footer text (plain text, blank = hidden)'],

        // Social profiles, linked from the public footer. Blank = not shown.
        'social.linkedin' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'LinkedIn'],
        'social.x' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'X'],
        'social.bluesky' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'Bluesky'],
        'social.facebook' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'Facebook'],
        'social.instagram' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'Instagram'],
        'social.youtube' => ['type' => 'url', 'default' => '', 'public' => true, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'YouTube'],

        // One announcement on every page, shown between its dates
        'announcement.text' => ['type' => 'string', 'default' => '', 'public' => false, 'optional' => true, 'label' => 'Announcement (plain text, blank = hidden)'],
        'announcement.link_url' => ['type' => 'url', 'default' => '', 'public' => false, 'optional' => true, 'pattern' => '#^https://#i', 'label' => 'Link (https, optional)'],
        'announcement.link_text' => ['type' => 'string', 'default' => '', 'public' => false, 'optional' => true, 'max_length' => 60, 'label' => 'Link text (blank = "Read more")'],
        'announcement.starts_on' => ['type' => 'date', 'default' => '', 'public' => false, 'optional' => true, 'label' => 'First day (UTC, blank = now)'],
        'announcement.ends_on' => ['type' => 'date', 'default' => '', 'public' => false, 'optional' => true, 'label' => 'Last day (UTC, blank = until you remove it)'],

        // Contact
        'contact.public_email' => ['type' => 'email', 'default' => 'contact@example.invalid', 'public' => true, 'label' => 'Public contact e-mail'],
        'contact.integration_contact_email' => ['type' => 'email', 'default' => 'api-contact@example.invalid', 'public' => false, 'label' => 'Contact e-mail sent to scholarly APIs (Crossref/OpenAlex polite pool)'],

        // Outgoing e-mail display (transport credentials stay in .env)
        'email.from_name' => ['type' => 'string', 'default' => 'Academic Network (Placeholder)', 'public' => false, 'label' => 'E-mail sender name'],
        'email.from_address' => ['type' => 'email', 'default' => 'no-reply@example.invalid', 'public' => false, 'label' => 'E-mail sender address (must be authorised with the mail provider)'],

        // Membership
        'membership.signature_style' => ['type' => 'string', 'default' => 'typed', 'public' => false, 'options' => ['typed' => 'Typed name', 'image' => 'Signature image, with the name below it'], 'label' => 'Signature on certificates'],
        'membership.signer_name' => ['type' => 'string', 'default' => '', 'public' => false, 'optional' => true, 'max_length' => 60, 'label' => 'Name of the person or office that signs (blank = the name of the site and "Membership Office")'],
        'membership.signer_title' => ['type' => 'string', 'default' => '', 'public' => false, 'optional' => true, 'max_length' => 60, 'label' => 'Title below that name (blank = "Issuing office" for the membership office, otherwise "Authorized signatory")'],
        'membership.certificate_regenerations_per_30_days' => ['type' => 'int', 'default' => 3, 'public' => false, 'label' => 'Certificate replacements a member may request per 30 days', 'min' => 1, 'max' => 20],
        'membership.linkedin_page_id' => ['type' => 'string', 'default' => '144319897', 'optional' => true, 'pattern' => '#^\d{1,20}$#', 'label' => 'LinkedIn page number (digits only; links certificates that members add to LinkedIn to our page)'],

        // Verification
        'verification.evidence_retention_days' => ['type' => 'int', 'default' => 90, 'public' => false, 'label' => 'Delete verification documents this many days after the final decision', 'min' => 7, 'max' => 730],
        'verification.work_email_valid_months' => ['type' => 'int', 'default' => 12, 'public' => false, 'label' => 'Work e-mail confirmations expire after (months)', 'min' => 1, 'max' => 36],
        'verification.more_info_timeout_days' => ['type' => 'int', 'default' => 30, 'public' => false, 'label' => 'Withdraw claims automatically when requested information is not provided within (days)', 'min' => 7, 'max' => 180],

        // When waiting work counts as late on the admin home (Attention). Reviewed requests keep the date they were given.
        'attention.urgent_report_hours' => ['type' => 'int', 'default' => 24, 'public' => false, 'label' => 'Urgent reports about members (hours)', 'min' => 1, 'max' => 168],
        'attention.report_days' => ['type' => 'int', 'default' => 2, 'public' => false, 'label' => 'Other reports about members (days)', 'min' => 1, 'max' => 60],
        'attention.appeal_days' => ['type' => 'int', 'default' => 7, 'public' => false, 'label' => 'Appeals (days)', 'min' => 1, 'max' => 60],
        'attention.verification_days' => ['type' => 'int', 'default' => 14, 'public' => false, 'label' => 'Verification requests (days; new requests only, and members are told this number)', 'min' => 1, 'max' => 60],
        'attention.other_days' => ['type' => 'int', 'default' => 5, 'public' => false, 'label' => 'Everything else (days)', 'min' => 1, 'max' => 60],

        // Privacy
        'privacy.deletion_cooling_off_days' => ['type' => 'int', 'default' => 14, 'public' => true, 'label' => 'Account deletion cooling-off period (days)', 'min' => 1, 'max' => 60],
        'privacy.export_link_days' => ['type' => 'int', 'default' => 7, 'public' => true, 'label' => 'Data export download links stay valid for (days)', 'min' => 1, 'max' => 30],

        // SEO
        'seo.title_template' => ['type' => 'string', 'default' => '%page% · %brand%', 'public' => false, 'label' => 'Title template (%page%, %brand%)'],
        'seo.index_verify_pages' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Allow search engines to show the verification pages of organizations (never those of people)'],
        'seo.allow_indexing' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Allow search engines to index the site (keep off until launch)'],
        'seo.gtm_id' => ['type' => 'string', 'default' => 'GTM-MM2SF994', 'public' => false, 'optional' => true, 'pattern' => '#^GTM-[A-Z0-9]{4,12}$#', 'label' => 'Google Tag Manager container (loads only after a visitor accepts; blank = no statistics and no cookie question)'],
        'seo.allow_ai_answers' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Allow AI assistants to look up public pages when they answer questions'],
        'seo.allow_ai_training' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Allow AI companies to collect public pages for training'],

        // Sign-ups. Existing members can always sign in.
        'registration.open' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Allow new people to create an account'],

        // Invitations to leads. Off until a sending service that allows them is set up.
        'invitations.enabled' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Send invitations to leads (only after the legal check)', 'needs' => ['mail.mailers.invitations.host', 'mail.mailers.invitations.username', 'mail.mailers.invitations.password']],
        'invitations.per_day' => ['type' => 'int', 'default' => 50, 'public' => false, 'label' => 'Most invitations in 24 hours. Start low and raise it slowly', 'min' => 1, 'max' => 12000],
        'invitations.per_hour' => ['type' => 'int', 'default' => 120, 'public' => false, 'label' => 'Most invitations in an hour, within the limit above. They go out evenly, every 5 minutes. Fewer are less likely to be seen as spam', 'min' => 1, 'max' => 500],
        'invitations.postal_address' => ['type' => 'string', 'default' => '', 'public' => false, 'optional' => true, 'label' => 'Postal address at the end of each invitation (many countries require it)'],

        // Services that need keys in .env. "needs" must be filled before staff can switch one on.
        'features.turnstile' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Cloudflare Turnstile check on forms', 'needs' => ['services.turnstile.site_key', 'services.turnstile.secret']],
        'features.google' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'People can sign in and sign up with Google', 'needs' => ['integrations.google.client_id', 'integrations.google.client_secret']],
        'features.orcid' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Members can connect their ORCID iD, and sign in with it', 'needs' => ['integrations.orcid.client_id', 'integrations.orcid.client_secret', 'integrations.orcid.terms_reviewed_on']],

        // Lists of people, organizations and content. The key is the first part of the address.
        'directories.members' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'All members (researchers and educators together)'],
        'directories.researchers' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Researchers'],
        'directories.educators' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Educators'],
        'directories.experts' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Reviewers and experts (members only)'],
        'directories.organizations' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Organizations'],
        'directories.universities' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Universities'],
        'directories.colleges' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Colleges'],
        'directories.research-organizations' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Research organizations'],
        'directories.journals' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Journals'],
        'directories.publishers' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Publishers'],
        'directories.publications' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Publications'],
        'directories.topics' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Topics'],
        'directories.collaborations' => ['type' => 'bool', 'default' => true, 'public' => false, 'label' => 'Collaboration requests'],

        // Policy
        'policy.operator_name' => ['type' => 'string', 'default' => '', 'public' => true, 'optional' => true, 'label' => 'Legal entity that runs the site (person, company or association), named in the privacy policy and terms'],
        'policy.operator_address' => ['type' => 'string', 'default' => '', 'public' => true, 'optional' => true, 'label' => 'Address of the legal entity'],
        'policy.governing_law' => ['type' => 'string', 'default' => '', 'public' => true, 'optional' => true, 'label' => 'Governing law / jurisdiction, shown in the terms (blank = "to be confirmed")'],
        'policy.founder_businesses' => ['type' => 'string', 'default' => '', 'public' => true, 'optional' => true, 'label' => 'Other businesses that the founder operates, for the conflict of interest page. A name, or a description such as "an academic publishing business"'],
        'policy.min_age' => ['type' => 'int', 'default' => 16, 'public' => true, 'label' => 'Minimum age to register', 'min' => 13, 'max' => 21],

        // Directories: a filter shows its number of results only from this size, so small groups are not singled out
        'search.min_filter_count' => ['type' => 'int', 'default' => 10, 'public' => false, 'label' => 'Directory filters show their count from (results)', 'min' => 1, 'max' => 1000],
        'search.topic_min_items' => ['type' => 'int', 'default' => 10, 'public' => false, 'label' => 'A topic gets a page from (public members and publications)', 'min' => 1, 'max' => 1000],

        // Partner journals: the same minimum for every journal and publisher
        'partners.min_discount' => ['type' => 'int', 'default' => 20, 'public' => false, 'label' => 'Partner journals: smallest discount on publication fees (percent)', 'min' => 1, 'max' => 100],

        // Supporting membership: optional, closed until staff switch it on and a partner journal is listed
        'supporters.open' => ['type' => 'bool', 'default' => false, 'public' => false, 'label' => 'Members can become supporters'],
        'supporters.year_price' => ['type' => 'int', 'default' => 50, 'public' => false, 'label' => 'Price for one year, in US dollars. Must match PayPal', 'min' => 1, 'max' => 10000],
        'supporters.year_url' => ['type' => 'url', 'default' => 'https://www.paypal.com/ncp/payment/STKXP887DGBAY', 'public' => false, 'optional' => true, 'pattern' => '#^https://www\.paypal\.com/#i', 'label' => 'PayPal link for one year'],
        'supporters.life_price' => ['type' => 'int', 'default' => 595, 'public' => false, 'label' => 'Price for life, in US dollars. Must match PayPal', 'min' => 1, 'max' => 10000],
        'supporters.life_url' => ['type' => 'url', 'default' => 'https://www.paypal.com/ncp/payment/LE68UYZHDA6PL', 'public' => false, 'optional' => true, 'pattern' => '#^https://www\.paypal\.com/#i', 'label' => 'PayPal link for life'],

        // Homepage: statistics stay hidden until real counts reach this number (never faked)
        'home.stats_threshold' => ['type' => 'int', 'default' => 100, 'public' => false, 'label' => 'Show homepage statistics once each count reaches', 'min' => 0, 'max' => 1000000],
    ],

    /*
    | Admin → Settings only shows whether each one is on the server. The values stay in .env.
    */
    'secrets' => [
        'Encryption key' => ['app.key'],
        'Database password' => ['database.connections.mysql.password'],
        'Redis password' => ['database.redis.default.password'],
        'E-mail sending' => ['mail.mailers.smtp.username', 'mail.mailers.smtp.password'],
        'Invitation sending' => ['mail.mailers.invitations.username', 'mail.mailers.invitations.password'],
        'Cloudflare Turnstile keys' => ['services.turnstile.site_key', 'services.turnstile.secret'],
        'Google sign-in keys' => ['integrations.google.client_id', 'integrations.google.client_secret'],
        'ORCID keys' => ['integrations.orcid.client_id', 'integrations.orcid.client_secret'],
        'OpenAlex key' => ['integrations.openalex.key'],
    ],

    /*
    | Usernames / slugs that can never be claimed (routes, system words, impersonation risks).
    */
    'reserved_slugs' => [
        'admin',
        'administrator',
        'app',
        'api',
        'auth',
        'login',
        'logout',
        'register',
        'join',
        'signup',
        'sign-in',
        'verify',
        'verification',
        'membership',
        'members',
        'profile',
        'profiles',
        'organization',
        'organizations',
        'journal',
        'journals',
        'publisher',
        'publishers',
        'publication',
        'publications',
        'search',
        'explore',
        'settings',
        'support',
        'help',
        'contact',
        'about',
        'privacy',
        'terms',
        'security',
        'staff',
        'moderator',
        'official',
        'team',
        'system',
        'root',
        'null',
        'undefined',
        'me',
        'you',
        'www',
        'mail',
        'email',
        'sitemap',
        'robots',
        'up',
        'status',
        'researchers',
        'educators',
        'experts',
        'institutions',
        'events',
        'opportunities',
        'cookies',
        'reports',
        'takedown',
        'takedowns',
        'copyright',
        'legal',
        'conduct',
        'accessibility',
        'leadership',
    ],
];
