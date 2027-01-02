<?php

namespace Modules\Networking;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\View\View as ViewInstance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Modules\Identity\Models\User;
use Modules\Moderation\Contracts\ReportablePosts;
use Modules\Networking\Console\PurgeCollaborationRequests;
use Modules\Networking\Console\PurgeConnectionRequests;
use Modules\Networking\Listeners\MoveFollowsToMergedOrganization;
use Modules\Networking\Services\Blocks;
use Modules\Networking\Services\Connections;
use Modules\Networking\Services\Follows;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Networking\Services\ReportableCollaborations;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Shared\ModuleServiceProvider;

class NetworkingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'networking';
    }

    public function register(): void
    {
        $this->app->scoped(Blocks::class);
        $this->app->bind(BlockChecker::class, Blocks::class);
        $this->app->scoped(Connections::class);
        $this->app->bind(ConnectionChecker::class, Connections::class);
        $this->app->bind(ReportablePosts::class, ReportableCollaborations::class);
        $this->app->tag([NetworkingPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('connections:purge')->dailyAt('03:50');
            $schedule->command('collaborations:purge')->dailyAt('03:55');
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeConnectionRequests::class, PurgeCollaborationRequests::class]);
        }
        Event::listen(OrganizationsMerged::class, MoveFollowsToMergedOrganization::class);
        // The pages belong to modules that do not know this one, so the button's data is added here.
        View::composer('profiles::show', fn (ViewInstance $view) => $this->profileButton($view));
        View::composer('organizations::show', fn (ViewInstance $view) => $this->organizationButton($view));
    }

    private function profileButton(ViewInstance $view): void
    {
        ['profile' => $profile, 'viewer' => $viewer] = $view->getData();
        if ($viewer->isOwner && $viewer->previewAs === null) {
            // For the member only: nobody else sees these numbers.
            $follows = $this->app->make(Follows::class);
            $view->with('network', [
                ['label' => 'Connections', 'count' => $this->app->make(Connections::class)->count($profile->user_id), 'url' => route('app.network.connections')],
                ['label' => 'Followers', 'count' => $follows->ofMembers('user_id', $profile->user_id)->count(), 'url' => route('app.network.following').'#followers'],
                ['label' => 'Following', 'count' => $follows->following($profile->user_id), 'url' => route('app.network.following')],
            ]);
        }
        if (! $viewer->isMember || $viewer->isOwner || $viewer->previewAs !== null) {
            return;
        }
        $on = $this->app->make(Follows::class)->has((int) Auth::id(), Follows::MEMBER, $profile->user_id);
        $view->with('follow', ['on' => $on, 'name' => $profile->display_name, 'url' => $on ? route('app.network.follow.member.remove', $profile->user->ulid) : route('app.network.follow.member', $profile->username)])
            ->with('connect', ['state' => $this->app->make(Connections::class)->state((int) Auth::id(), $profile->user_id), 'name' => $profile->display_name, 'username' => $profile->username]);
    }

    private function organizationButton(ViewInstance $view): void
    {
        $organization = $view->getData()['organization'];
        $user = Auth::user();
        if (! $user instanceof User || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return;
        }
        $on = $this->app->make(Follows::class)->has($user->id, Follows::ORGANIZATION, $organization->id);
        $view->with('follow', ['on' => $on, 'name' => $organization->official_name, 'url' => $on ? route('app.network.follow.organization.remove', $organization->ulid) : route('app.network.follow.organization', $organization->slug)]);
    }
}
