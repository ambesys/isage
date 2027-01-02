<?php

namespace Modules\Notifications\Support;

/**
 * Every notification the platform sends (docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §6).
 * `required` types cannot be switched off: they concern account security,
 * account status or a request the member made themselves. `staff` types are
 * shown only to staff in the notification settings, `outside` types go to people
 * without an account and are in nobody's settings.
 */
final class NotificationTypes
{
    /** @var array<string, array{label: string, group: string, mail: bool, in_app: bool, required: bool, staff?: bool, outside?: bool}> */
    public const TYPES = [
        'welcome' => ['label' => 'Welcome message', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => false],
        'security_alert' => ['label' => 'Security alerts (new sign-in, password or two-factor changes)', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => true],
        'account_status' => ['label' => 'Account and membership status changes', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => true],
        'data_request' => ['label' => 'Data export and account deletion', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => true],
        'membership_activated' => ['label' => 'Membership activated', 'group' => 'Membership', 'mail' => true, 'in_app' => true, 'required' => false],
        'certificate_ready' => ['label' => 'Certificate ready', 'group' => 'Membership', 'mail' => true, 'in_app' => true, 'required' => false],
        'verification_update' => ['label' => 'Verification: submitted, approved, rejected, information requested, revoked', 'group' => 'Verification', 'mail' => true, 'in_app' => true, 'required' => false],
        'verification_expiring' => ['label' => 'Verification expiring soon', 'group' => 'Verification', 'mail' => true, 'in_app' => true, 'required' => false],
        'affiliation_confirmation' => ['label' => 'Members asking your organization to confirm an affiliation', 'group' => 'Organizations', 'mail' => true, 'in_app' => true, 'required' => false],
        'organization_update' => ['label' => 'Organization claims, representative changes and ROR updates', 'group' => 'Organizations', 'mail' => true, 'in_app' => true, 'required' => false],
        'representative_invitation' => ['label' => 'Invitations to represent an organization', 'group' => 'Organizations', 'mail' => true, 'in_app' => true, 'required' => true],
        'moderation_decision' => ['label' => 'Decisions by our staff about your profile or account', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => true],
        'report_result' => ['label' => 'Results of reports you sent', 'group' => 'Account', 'mail' => true, 'in_app' => true, 'required' => false],
        'news' => ['label' => 'News from us, at most once a month', 'group' => 'News', 'mail' => true, 'in_app' => true, 'required' => false],
        'moderation_queue' => ['label' => 'Members who were reported (staff)', 'group' => 'Staff', 'mail' => true, 'in_app' => true, 'required' => false, 'staff' => true],
        'new_follower' => ['label' => 'Someone follows you', 'group' => 'Network', 'mail' => false, 'in_app' => true, 'required' => false],
        'connection_request' => ['label' => 'Someone would like to connect', 'group' => 'Network', 'mail' => true, 'in_app' => true, 'required' => false],
        'connection_accepted' => ['label' => 'Someone accepted your request', 'group' => 'Network', 'mail' => false, 'in_app' => true, 'required' => false],
        'invite_reminder' => ['label' => 'One reminder that you can invite colleagues', 'group' => 'Network', 'mail' => true, 'in_app' => true, 'required' => false],
        'collaboration_check' => ['label' => 'Checks of your collaboration requests', 'group' => 'Network', 'mail' => true, 'in_app' => true, 'required' => false],
        'collaboration_reply' => ['label' => 'Replies to your collaboration requests', 'group' => 'Network', 'mail' => true, 'in_app' => true, 'required' => false],
        'collaboration_answer' => ['label' => 'Answers to replies you sent', 'group' => 'Network', 'mail' => true, 'in_app' => true, 'required' => false],
        'collaboration_queue' => ['label' => 'Collaboration requests to check (staff)', 'group' => 'Staff', 'mail' => true, 'in_app' => true, 'required' => false, 'staff' => true],
        'server_alert' => ['label' => 'Server problems: disk space, backups, failed jobs (staff)', 'group' => 'Staff', 'mail' => true, 'in_app' => true, 'required' => false, 'staff' => true],
        'contact_message' => ['label' => 'Messages from the contact form (staff)', 'group' => 'Staff', 'mail' => true, 'in_app' => true, 'required' => false, 'staff' => true],
        'data_import' => ['label' => 'Data imports and organization updates (staff)', 'group' => 'Staff', 'mail' => true, 'in_app' => true, 'required' => false, 'staff' => true],
        'lead_invitation' => ['label' => 'Invitations to join, for people without an account', 'group' => 'Invitations', 'mail' => true, 'in_app' => false, 'required' => true, 'outside' => true],
    ];

    /** @return array{label: string, group: string, mail: bool, in_app: bool, required: bool, staff?: bool, outside?: bool} */
    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? throw new \InvalidArgumentException("Unknown notification type [{$type}].");
    }
}
