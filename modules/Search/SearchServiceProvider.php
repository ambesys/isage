<?php

namespace Modules\Search;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPreference;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationDepartment;
use Modules\Profiles\Contracts\RelatedProfiles;
use Modules\Profiles\Events\ProfileChanged;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Search\Console\BuildSitemaps;
use Modules\Search\Console\CheckPages;
use Modules\Search\Console\RebuildSearch;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Jobs\RefreshMember;
use Modules\Search\Jobs\RefreshOrganizationPeople;
use Modules\Search\Jobs\RefreshSearchDocument;
use Modules\Search\Services\DatabaseSearchEngine;
use Modules\Search\Services\PeopleOfOrganization;
use Modules\Search\Services\RelatedMembers;
use Modules\Search\Support\EntityType;
use Modules\Shared\ModuleServiceProvider;
use Modules\Shared\Support\ClientNetwork;

class SearchServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'search';
    }

    public function register(): void
    {
        $this->app->bind(SearchEngine::class, DatabaseSearchEngine::class);
        $this->app->bind(OrganizationPeople::class, PeopleOfOrganization::class);
        $this->app->bind(RelatedProfiles::class, RelatedMembers::class);
    }

    protected function bootModule(): void
    {
        $this->followMembers();
        $this->followOrganizations();
        $this->followPublications();

        // Slows down copying of the member list. Signed-in members are counted per account.
        RateLimiter::for('directory', fn (Request $request) => Limit::perMinute(60)
            ->by('directory|'.($request->user() !== null ? 'u'.$request->user()->getAuthIdentifier() : ClientNetwork::key($request->ip()))));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('search:rebuild')->dailyAt('02:40')->withoutOverlapping(180)->runInBackground();
            // Every hour, so that a member who changes their mind is soon left out.
            $schedule->command('seo:check')->dailyAt('05:10')->withoutOverlapping(120)->runInBackground();
            $schedule->command('sitemaps:build')->hourlyAt(20)->withoutOverlapping(120)->runInBackground();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildSearch::class, BuildSitemaps::class, CheckPages::class]);
        }
    }

    private function followMembers(): void
    {
        $member = fn (int $userId) => RefreshMember::dispatch($userId);

        User::updated(fn (User $u) => $u->wasChanged(['status', 'email_verified_at']) ? $member($u->id) : null);
        User::deleted(fn (User $u) => $member($u->id));
        User::restored(fn (User $u) => $member($u->id));
        UserPreference::saved(fn (UserPreference $p) => $member($p->user_id));
        Membership::saved(fn (Membership $m) => $m->user_id !== null ? $member($m->user_id) : null);
        IndividualProfile::saved(fn (IndividualProfile $p) => $member($p->user_id));
        IndividualProfile::deleted(fn (IndividualProfile $p) => $member($p->user_id));
        OrganizationAffiliation::saved(fn (OrganizationAffiliation $a) => RefreshSearchDocument::dispatch(EntityType::PERSON, $a->user_id));
        OrganizationAffiliation::deleted(fn (OrganizationAffiliation $a) => RefreshSearchDocument::dispatch(EntityType::PERSON, $a->user_id));

        Event::listen(ProfileChanged::class, fn (ProfileChanged $e) => $member($e->userId));
        Event::listen(AcademicRolesChanged::class, fn (AcademicRolesChanged $e) => $member($e->user->id));
    }

    private function followOrganizations(): void
    {
        $organization = fn (int $id) => RefreshSearchDocument::dispatch(EntityType::ORGANIZATION, $id);

        Organization::saved(function (Organization $o) use ($organization): void {
            $organization($o->id);
            if ($o->wasChanged(['official_name', 'short_name', 'status'])) {
                RefreshOrganizationPeople::dispatch($o->id);
            }
        });
        Organization::deleted(function (Organization $o) use ($organization): void {
            $organization($o->id);
            RefreshOrganizationPeople::dispatch($o->id);
        });
        OrganizationDepartment::saved(fn (OrganizationDepartment $d) => $organization($d->organization_id));
        OrganizationDepartment::deleted(fn (OrganizationDepartment $d) => $organization($d->organization_id));

        // A ROR ID brings the other names of an institution with it.
        LinkedIdentifier::saved(fn (LinkedIdentifier $i) => $i->organization_id !== null ? $organization($i->organization_id) : null);
        LinkedIdentifier::deleted(fn (LinkedIdentifier $i) => $i->organization_id !== null ? $organization($i->organization_id) : null);

        Event::listen(OrganizationsMerged::class, function (OrganizationsMerged $e) use ($organization): void {
            $organization($e->kept->id);
            RefreshOrganizationPeople::dispatch($e->kept->id);
        });
    }

    private function followPublications(): void
    {
        $publication = fn (int $id) => RefreshSearchDocument::dispatch(EntityType::PUBLICATION, $id);

        Publication::saved(fn (Publication $p) => $publication($p->id));
        Publication::deleted(fn (Publication $p) => $publication($p->id));
        PublicationClaim::saved(fn (PublicationClaim $c) => $publication($c->publication_id));
        PublicationClaim::deleted(fn (PublicationClaim $c) => $publication($c->publication_id));
    }
}
