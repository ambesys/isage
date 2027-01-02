<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\AuditController;
use Modules\Admin\Http\Controllers\BlogPostsController;
use Modules\Admin\Http\Controllers\BulkMembersController;
use Modules\Admin\Http\Controllers\CollaborationsController;
use Modules\Admin\Http\Controllers\ContactMessagesController;
use Modules\Admin\Http\Controllers\DashboardController;
use Modules\Admin\Http\Controllers\EditOrganizationController;
use Modules\Admin\Http\Controllers\EmailDomainsController;
use Modules\Admin\Http\Controllers\EmailTemplatesController;
use Modules\Admin\Http\Controllers\IdentifiersController;
use Modules\Admin\Http\Controllers\InvitedByMembersController;
use Modules\Admin\Http\Controllers\LeadsController;
use Modules\Admin\Http\Controllers\MemberProfileController;
use Modules\Admin\Http\Controllers\MembersController;
use Modules\Admin\Http\Controllers\MembershipsController;
use Modules\Admin\Http\Controllers\MergeOrganizationsController;
use Modules\Admin\Http\Controllers\ModerationController;
use Modules\Admin\Http\Controllers\NameChangesController;
use Modules\Admin\Http\Controllers\OrganizationsController;
use Modules\Admin\Http\Controllers\PagesController;
use Modules\Admin\Http\Controllers\PartnerOffersController;
use Modules\Admin\Http\Controllers\PublicationReportsController;
use Modules\Admin\Http\Controllers\RorUpdatesController;
use Modules\Admin\Http\Controllers\SeoController;
use Modules\Admin\Http\Controllers\SettingsController;
use Modules\Admin\Http\Controllers\StatisticsController;
use Modules\Admin\Http\Controllers\SupportersController;
use Modules\Admin\Http\Controllers\VerificationController;
use Modules\Platform\Pages\PageCatalog;
use Modules\Profiles\Support\ProfileSections;

// Prefix /admin, name admin.* — see Modules\Shared\ModuleServiceProvider.
Route::middleware(['auth', 'verified', 'staff'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/statistics', [StatisticsController::class, 'index'])->middleware('can:reports.view')->name('statistics');
    Route::get('/statistics/export', [StatisticsController::class, 'export'])->middleware(['can:reports.view', 'can:reports.export_csv', 'throttle:10,1'])->name('statistics.export');

    Route::middleware('can:members.view')->group(function () {
        Route::get('/members', [MembersController::class, 'index'])->name('members.index');
        Route::post('/members/bulk', BulkMembersController::class)->middleware('throttle:20,1')->name('members.bulk');
        Route::get('/members/{user}', [MembersController::class, 'show'])->name('members.show');
        Route::post('/members/{user}/password-link', [MembersController::class, 'sendPasswordLink'])->middleware(['can:members.view_private_fields', 'throttle:10,60'])->name('members.password-link');
        Route::put('/members/{user}/status', [MembersController::class, 'updateStatus'])->name('members.status');
        Route::put('/members/{user}/staff-roles', [MembersController::class, 'updateStaffRoles'])->name('members.staff-roles');
    });

    // No role holds members.edit_profile, so only Super Administrators can correct a profile.
    Route::middleware(['can:members.edit_profile', 'throttle:60,1'])->prefix('/members/{user}/profile')->name('members.profile.')->group(function () {
        Route::get('/', [MemberProfileController::class, 'edit'])->name('edit');
        Route::put('/basics', [MemberProfileController::class, 'basics'])->name('basics');
        Route::put('/name', [MemberProfileController::class, 'name'])->name('name');
        Route::put('/roles', [MemberProfileController::class, 'roles'])->name('roles');
        Route::put('/subjects', [MemberProfileController::class, 'subjects'])->name('subjects');
        Route::put('/interests', [MemberProfileController::class, 'interests'])->name('interests');
        Route::delete('/photo', [MemberProfileController::class, 'removePhoto'])->name('photo');
        Route::whereIn('section', array_keys(ProfileSections::items()))->group(function () {
            Route::post('/{section}', [MemberProfileController::class, 'addEntry'])->name('entry.add');
            Route::put('/{section}/{ulid}', [MemberProfileController::class, 'changeEntry'])->name('entry.change');
            Route::delete('/{section}/{ulid}', [MemberProfileController::class, 'removeEntry'])->name('entry.remove');
        });
    });

    Route::middleware('can:members.view')->group(function () {
        Route::get('/memberships', [MembershipsController::class, 'index'])->name('memberships.index');
        Route::get('/memberships/{membership}', [MembershipsController::class, 'show'])->name('memberships.show');
    });
    Route::middleware('can:memberships.manage_lifecycle')->group(function () {
        Route::put('/memberships/{membership}/status', [MembershipsController::class, 'updateStatus'])->name('memberships.status');
        Route::post('/memberships/{membership}/certificate', [MembershipsController::class, 'regenerate'])->name('memberships.regenerate');
    });
    Route::post('/certificates/{certificate}/revoke', [MembershipsController::class, 'revokeCertificate'])->middleware('can:memberships.revoke_certificate')->name('certificates.revoke');
    Route::middleware('can:memberships.configure')->group(function () {
        Route::get('/certificate-templates', [MembershipsController::class, 'templates'])->name('certificate-templates.index');
        Route::put('/certificate-templates/{template}', [MembershipsController::class, 'updateTemplate'])->name('certificate-templates.update');
        Route::post('/certificate-templates/{template}/activate', [MembershipsController::class, 'activateTemplate'])->name('certificate-templates.activate');
        Route::get('/certificate-templates/{template}/preview', [MembershipsController::class, 'previewTemplate'])->name('certificate-templates.preview');
    });

    Route::middleware('can:verification.decide_individual')->prefix('/name-changes')->name('name-changes.')->group(function () {
        Route::get('/', [NameChangesController::class, 'index'])->name('index');
        Route::post('/{change}/approve', [NameChangesController::class, 'approve'])->name('approve');
        Route::post('/{change}/decline', [NameChangesController::class, 'decline'])->name('decline');
    });

    Route::middleware('can:support.tickets')->prefix('/messages')->name('messages.')->group(function () {
        Route::get('/', [ContactMessagesController::class, 'index'])->name('index');
        Route::get('/{ticket}', [ContactMessagesController::class, 'show'])->name('show');
        Route::put('/{ticket}', [ContactMessagesController::class, 'update'])->name('update');
    });

    Route::middleware('can:publications.resolve_corrections')->group(function () {
        Route::get('/publications', [PublicationReportsController::class, 'index'])->name('publications.index');
        Route::post('/publications/reports/{report}/dismiss', [PublicationReportsController::class, 'dismiss'])->name('publications.reports.dismiss');
        Route::post('/publications/reports/{report}/refresh', [PublicationReportsController::class, 'refresh'])->name('publications.reports.refresh');
        Route::post('/publications/reports/{report}/hide', [PublicationReportsController::class, 'hide'])->name('publications.reports.hide');
    });

    Route::middleware('can:moderation.view_reports')->prefix('/collaborations')->name('collaborations.')->group(function () {
        Route::get('/', [CollaborationsController::class, 'index'])->name('index');
        Route::post('/{ulid}/accept', [CollaborationsController::class, 'accept'])->middleware('can:moderation.act')->name('accept');
        Route::post('/{ulid}/return', [CollaborationsController::class, 'return'])->middleware('can:moderation.act')->name('return');
    });

    Route::middleware('can:moderation.view_reports')->prefix('/moderation')->name('moderation.')->group(function () {
        Route::get('/', [ModerationController::class, 'index'])->name('index');
        Route::get('/{case}', [ModerationController::class, 'show'])->name('show');
        Route::post('/{case}/decide', [ModerationController::class, 'decide'])->middleware('can:moderation.act')->name('decide');
        Route::post('/{case}/lift', [ModerationController::class, 'lift'])->middleware('can:moderation.act')->name('lift');
        Route::post('/{case}/appeal', [ModerationController::class, 'appeal'])->middleware('can:moderation.decide_appeals')->name('appeal');
    });

    // No role holds leads.manage, so only Super Administrators get in.
    Route::middleware('can:leads.manage')->prefix('/leads')->name('leads.')->group(function () {
        Route::get('/', [LeadsController::class, 'index'])->name('index');
        Route::get('/by-members', InvitedByMembersController::class)->name('by-members');
        Route::get('/import', [LeadsController::class, 'create'])->name('import');
        Route::post('/import', [LeadsController::class, 'store'])->middleware('throttle:20,1')->name('import.store');
        Route::delete('/imports/{import}', [LeadsController::class, 'undo'])->name('import.undo');
        Route::post('/remove', [LeadsController::class, 'remove'])->name('remove');
        Route::post('/invite', [LeadsController::class, 'invite'])->name('invite');
        Route::post('/invite/cancel', [LeadsController::class, 'cancelInvitations'])->name('invite.cancel');
    });

    Route::middleware('can:memberships.manage_lifecycle')->prefix('/supporters')->name('supporters.')->group(function () {
        Route::get('/', [SupportersController::class, 'index'])->name('index');
        Route::post('/', [SupportersController::class, 'store'])->name('store');
        Route::post('/{payment}/confirm', [SupportersController::class, 'confirm'])->name('confirm');
        Route::post('/{payment}/decline', [SupportersController::class, 'decline'])->name('decline');
        Route::post('/{payment}/end', [SupportersController::class, 'end'])->name('end');
    });

    Route::get('/organizations', [OrganizationsController::class, 'index'])->middleware('can:organizations.manage')->name('organizations.index');
    Route::get('/organizations/{organization}/edit', [EditOrganizationController::class, 'show'])->middleware('can:organizations.manage')->name('organizations.edit');
    Route::put('/organizations/{organization}', [EditOrganizationController::class, 'update'])->middleware('can:organizations.manage')->name('organizations.update');
    Route::get('/organizations/{organization}/merge', [MergeOrganizationsController::class, 'show'])->middleware('can:organizations.manage')->name('organizations.merge');
    Route::post('/organizations/{organization}/merge', [MergeOrganizationsController::class, 'store'])->middleware('can:organizations.manage')->name('organizations.merge.store');
    Route::middleware('can:organizations.manage')->prefix('/organizations/email-domains')->name('email-domains.')->group(function () {
        Route::get('/', [EmailDomainsController::class, 'index'])->name('index');
        Route::post('/{domain}/approve', [EmailDomainsController::class, 'approve'])->name('approve');
        Route::post('/{domain}/decline', [EmailDomainsController::class, 'decline'])->name('decline');
        Route::post('/{domain}/withdraw', [EmailDomainsController::class, 'withdraw'])->name('withdraw');
    });
    Route::get('/organizations/ror-updates', [RorUpdatesController::class, 'index'])->middleware('can:organizations.manage')->name('ror-updates.index');
    Route::post('/organizations/ror-updates/{proposal}', [RorUpdatesController::class, 'decide'])->middleware('can:organizations.manage')->name('ror-updates.decide');

    Route::middleware('can:organizations.manage')->prefix('/organizations/partners')->name('partners.')->group(function () {
        Route::get('/', [PartnerOffersController::class, 'index'])->name('index');
        Route::post('/{offer}/approve', [PartnerOffersController::class, 'approve'])->name('approve');
        Route::post('/{offer}/decline', [PartnerOffersController::class, 'decline'])->name('decline');
        Route::post('/{offer}/remove', [PartnerOffersController::class, 'remove'])->name('remove');
    });

    Route::middleware('can:organizations.manage')->prefix('/organizations/identifiers')->name('identifiers.')->group(function () {
        Route::get('/', [IdentifiersController::class, 'index'])->name('index');
        Route::get('/{identifier}/registry', [IdentifiersController::class, 'registry'])->middleware('throttle:30,1')->name('registry');
        Route::post('/{identifier}/approve', [IdentifiersController::class, 'approve'])->name('approve');
        Route::post('/{identifier}/reject', [IdentifiersController::class, 'reject'])->name('reject');
    });

    // Verification queue (organization claims are reviewed here too).
    Route::middleware('can:verification.view_queue')->prefix('/verification')->name('verification.')->group(function () {
        Route::get('/', [VerificationController::class, 'index'])->name('index');
        Route::get('/reason-codes', [VerificationController::class, 'reasonCodes'])->middleware('can:verification.revoke')->name('reason-codes');
        Route::post('/reason-codes', [VerificationController::class, 'storeReasonCode'])->middleware('can:verification.revoke')->name('reason-codes.store');
        Route::put('/reason-codes/{reasonCode}', [VerificationController::class, 'updateReasonCode'])->middleware('can:verification.revoke')->name('reason-codes.update');
        Route::get('/evidence/{evidence}', [VerificationController::class, 'evidence'])->middleware('throttle:60,1')->name('evidence');
        Route::get('/evidence/{evidence}/stream', [VerificationController::class, 'stream'])->middleware(['signed', 'throttle:60,1'])->name('evidence.stream');
        Route::post('/claims/{claim}/revoke', [VerificationController::class, 'revoke'])->name('revoke');
        Route::get('/{verification}', [VerificationController::class, 'show'])->name('show');
        Route::post('/{verification}/assign', [VerificationController::class, 'assign'])->name('assign');
        Route::post('/{verification}/approve', [VerificationController::class, 'approve'])->name('approve');
        Route::post('/{verification}/reject', [VerificationController::class, 'reject'])->name('reject');
        Route::post('/{verification}/request-info', [VerificationController::class, 'requestInfo'])->name('request-info');
        Route::post('/{verification}/escalate', [VerificationController::class, 'escalate'])->name('escalate');
    });

    Route::middleware('can:settings.general')->prefix('/blog')->name('blog.')->group(function () {
        Route::get('/', [BlogPostsController::class, 'index'])->name('index');
        Route::get('/new', [BlogPostsController::class, 'create'])->name('create');
        Route::post('/', [BlogPostsController::class, 'store'])->name('store');
        Route::prefix('/{post}')->whereNumber('post')->group(function () {
            Route::get('/', [BlogPostsController::class, 'edit'])->name('edit');
            Route::put('/', [BlogPostsController::class, 'update'])->name('update');
            Route::delete('/', [BlogPostsController::class, 'destroy'])->name('destroy');
            Route::get('/preview', [BlogPostsController::class, 'preview'])->name('preview');
        });
    });

    Route::middleware('can:settings.general')->prefix('/pages')->name('pages.')->group(function () {
        Route::get('/', [PagesController::class, 'index'])->name('index');
        Route::prefix('/{page}')->whereIn('page', array_keys(PageCatalog::PAGES))->group(function () {
            Route::get('/', [PagesController::class, 'edit'])->name('edit');
            Route::put('/', [PagesController::class, 'update'])->name('update');
            Route::delete('/', [PagesController::class, 'discard'])->name('discard');
            Route::get('/preview', [PagesController::class, 'preview'])->name('preview');
            Route::post('/publish', [PagesController::class, 'publish'])->name('publish');
            Route::post('/restore/{version}', [PagesController::class, 'restore'])->whereNumber('version')->name('restore');
        });
    });

    Route::middleware('can:settings.general')->prefix('/emails')->name('emails.')->group(function () {
        Route::get('/', [EmailTemplatesController::class, 'index'])->name('index');
        Route::prefix('/{type}')->whereIn('type', array_keys(EmailTemplatesController::types()))->group(function () {
            Route::get('/', [EmailTemplatesController::class, 'edit'])->name('edit');
            Route::put('/', [EmailTemplatesController::class, 'update'])->name('update');
            Route::delete('/', [EmailTemplatesController::class, 'reset'])->name('reset');
            Route::post('/preview', [EmailTemplatesController::class, 'preview'])->middleware('throttle:60,1')->name('preview');
        });
    });

    Route::get('/settings', [SettingsController::class, 'edit'])->middleware('can:settings.general')->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('can:settings.general')->name('settings.update');
    Route::post('/settings/signature', [SettingsController::class, 'uploadSignature'])->middleware('can:settings.general')->name('settings.signature');
    Route::delete('/settings/signature', [SettingsController::class, 'removeSignature'])->middleware('can:settings.general')->name('settings.signature.destroy');
    Route::post('/settings/assets', [SettingsController::class, 'uploadAsset'])->name('settings.assets');
    Route::delete('/settings/assets/{kind}', [SettingsController::class, 'removeAsset'])->name('settings.assets.destroy');

    Route::middleware('can:seo.manage')->prefix('/seo')->name('seo.')->group(function () {
        Route::get('/', [SeoController::class, 'index'])->name('index');
        Route::post('/run/{task}', [SeoController::class, 'run'])->whereIn('task', ['check', 'sitemaps'])->middleware(['can:seo.run_sitemaps', 'throttle:6,1'])->name('run');
        Route::post('/redirects', [SeoController::class, 'store'])->name('redirects.store');
        Route::delete('/redirects/{redirect}', [SeoController::class, 'destroy'])->name('redirects.destroy');
        Route::delete('/missing/{page}', [SeoController::class, 'dismiss'])->name('missing.dismiss');
    });
    Route::get('/audit', AuditController::class)->middleware('can:audit.view')->name('audit');
});
