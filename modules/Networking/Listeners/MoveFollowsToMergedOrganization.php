<?php

namespace Modules\Networking\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Organizations\Events\OrganizationsMerged;

class MoveFollowsToMergedOrganization
{
    public function handle(OrganizationsMerged $event): void
    {
        $already = DB::table('follows')->where('organization_id', $event->kept->id)->pluck('follower_id');
        $event->moved['follows'] = DB::table('follows')->where('organization_id', $event->duplicate->id)->whereNotIn('follower_id', $already)
            ->update(['organization_id' => $event->kept->id]);
        DB::table('follows')->where('organization_id', $event->duplicate->id)->delete();
    }
}
