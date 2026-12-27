<?php

use Modules\Admin\AdminServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Integrations\IntegrationsServiceProvider;
use Modules\Leads\LeadsServiceProvider;
use Modules\Membership\MembershipServiceProvider;
use Modules\Moderation\ModerationServiceProvider;
use Modules\Networking\NetworkingServiceProvider;
use Modules\Notifications\NotificationsServiceProvider;
use Modules\Organizations\OrganizationsServiceProvider;
use Modules\Platform\PlatformServiceProvider;
use Modules\Profiles\ProfilesServiceProvider;
use Modules\Publications\PublicationsServiceProvider;
use Modules\Search\SearchServiceProvider;
use Modules\Verification\VerificationServiceProvider;

/*
|--------------------------------------------------------------------------
| Domain modules
|--------------------------------------------------------------------------
|
| Each module lives in /modules/{Name} under the Modules\{Name} namespace and
| registers itself through a ModuleServiceProvider. Order matters: a module
| must be listed after the modules it depends on (see docs/SYSTEM_ARCHITECTURE.md §3).
|
*/

return [
    'providers' => [
        PlatformServiceProvider::class,
        IdentityServiceProvider::class,
        NotificationsServiceProvider::class,
        IntegrationsServiceProvider::class,
        OrganizationsServiceProvider::class,
        ProfilesServiceProvider::class,
        ModerationServiceProvider::class,
        NetworkingServiceProvider::class,
        PublicationsServiceProvider::class,
        MembershipServiceProvider::class,
        SearchServiceProvider::class,
        VerificationServiceProvider::class,
        LeadsServiceProvider::class,
        AdminServiceProvider::class,
    ],
];
