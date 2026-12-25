<?php

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Platform staff roles and granular permissions — docs/NAVIGATION_AND_PERMISSIONS.md §5.
 * Permissions are synced on every run so the matrix in code is the source of truth.
 */
class StaffRolesSeeder extends Seeder
{
    public const PERMISSIONS = [
        'admin.access', 'dashboard.view_full',
        'members.view', 'members.view_private_fields', 'members.suspend',
        'memberships.manage_lifecycle', 'memberships.revoke_certificate', 'memberships.configure',
        'verification.view_queue', 'verification.view_queue_all', 'verification.view_evidence', 'verification.decide', 'verification.decide_individual', 'verification.revoke',
        'organizations.manage', 'organizations.assign_representatives', 'organizations.merge',
        'publications.manage', 'publications.resolve_corrections',
        'moderation.view_reports', 'moderation.act', 'moderation.decide_appeals',
        'events.approve', 'opportunities.approve',
        'seo.manage', 'seo.run_sitemaps',
        'integrations.manage',
        'reports.view', 'reports.export_csv',
        'support.tickets',
        'settings.general', 'settings.brand',
        'staff.manage',
        'audit.view',
        'system.health',
    ];

    public const ROLES = [
        // Super Administrator receives every permission (see Gate::before in IdentityServiceProvider).
        'super_admin' => ['label' => 'Super Administrator', 'permissions' => ['*']],
        'platform_admin' => ['label' => 'Platform Administrator', 'permissions' => [
            'admin.access', 'dashboard.view_full', 'members.view', 'members.view_private_fields', 'members.suspend',
            'memberships.manage_lifecycle', 'memberships.revoke_certificate', 'memberships.configure',
            'verification.view_queue', 'verification.view_queue_all', 'organizations.manage', 'organizations.assign_representatives', 'organizations.merge',
            'publications.manage', 'publications.resolve_corrections', 'moderation.view_reports', 'moderation.act',
            'moderation.decide_appeals', 'events.approve', 'opportunities.approve', 'seo.manage', 'seo.run_sitemaps',
            'integrations.manage', 'reports.view', 'reports.export_csv', 'support.tickets', 'settings.general',
            'audit.view', 'system.health',
        ]],
        'membership_admin' => ['label' => 'Membership Administrator', 'permissions' => [
            'admin.access', 'members.view', 'members.view_private_fields', 'members.suspend',
            'memberships.manage_lifecycle', 'memberships.revoke_certificate', 'verification.view_queue', 'verification.view_queue_all', 'reports.view', 'support.tickets',
        ]],
        'verification_officer' => ['label' => 'Verification Officer', 'permissions' => [
            'admin.access', 'members.view', 'verification.view_queue', 'verification.view_queue_all', 'verification.view_evidence', 'verification.decide',
            'verification.decide_individual', 'verification.revoke', 'audit.view',
        ]],
        'organization_admin' => ['label' => 'Organization Administrator', 'permissions' => [
            'admin.access', 'members.view', 'verification.view_queue', 'verification.view_evidence', 'verification.decide',
            'organizations.manage', 'organizations.assign_representatives', 'organizations.merge',
        ]],
        'content_moderator' => ['label' => 'Content Moderator', 'permissions' => [
            'admin.access', 'members.view', 'publications.manage', 'publications.resolve_corrections',
            'moderation.view_reports', 'moderation.act', 'events.approve', 'opportunities.approve',
        ]],
        'community_moderator' => ['label' => 'Community Moderator', 'permissions' => [
            'admin.access', 'members.view', 'members.suspend', 'moderation.view_reports', 'moderation.act',
        ]],
        'seo_manager' => ['label' => 'SEO Manager', 'permissions' => [
            'admin.access', 'seo.manage', 'seo.run_sitemaps', 'reports.view',
        ]],
        'event_manager' => ['label' => 'Event Manager', 'permissions' => [
            'admin.access', 'events.approve', 'opportunities.approve',
        ]],
        'support_admin' => ['label' => 'Support Administrator', 'permissions' => [
            'admin.access', 'members.view', 'members.view_private_fields', 'moderation.view_reports', 'support.tickets',
        ]],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLES as $name => $definition) {
            $role = Role::findOrCreate($name, 'web');
            $role->syncPermissions($definition['permissions'] === ['*'] ? self::PERMISSIONS : $definition['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function label(string $role): string
    {
        return self::ROLES[$role]['label'] ?? $role;
    }
}
