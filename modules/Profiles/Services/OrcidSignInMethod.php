<?php

namespace Modules\Profiles\Services;

use Modules\Identity\Contracts\SignInMethod;
use Modules\Identity\Models\User;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Profiles\Models\ProfileLink;

class OrcidSignInMethod implements SignInMethod
{
    public function __construct(private readonly OrcidClient $orcid) {}

    public function key(): string
    {
        return 'orcid';
    }

    public function status(User $user): array
    {
        $link = ProfileLink::query()->where('user_id', $user->id)->where('type', 'orcid')->where('status', 'verified')->first();

        return ['enabled' => $this->orcid->isEnabled(), 'connected_at' => $link?->verified_at?->isoFormat('D MMMM YYYY'), 'id' => $link?->value];
    }
}
