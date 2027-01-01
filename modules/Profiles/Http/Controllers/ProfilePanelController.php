<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Organizations\Services\RequestedOrganization;
use Modules\Platform\Http\Middleware\SecurityHeaders;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\BasicsForm;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;

/** The form of one part of the profile, in a popup over the member's own profile page. */
class ProfilePanelController
{
    public function __construct(private readonly BasicsForm $basics, private readonly ProfileEditor $editor, private readonly RequestedOrganization $organization, private readonly OrcidClient $orcid) {}

    public function __invoke(Request $request, string $section): Response
    {
        $request->attributes->set(SecurityHeaders::OWN_FRAME, true);
        $profile = IndividualProfile::query()->with(['photo', 'sectionVisibility'])->where('user_id', $request->user()->id)->firstOrFail();

        return Inertia::render('App/Profile/Panel', ['part' => $section] + match (true) {
            $section === 'links' => ['orcid' => $this->orcid($profile)],
            // From "I work or study here": the form opens with this organization chosen.
            $section === 'affiliations' => ['organization' => $this->organization->from($request)],
            default => [],
        } + (ProfileSections::isItemSection($section)
            ? ['section' => $this->editor->sections($profile, [$section])[0], 'countries' => Countries::getNames()]
            : $this->basics->props($request, $profile)));
    }

    /** @return array{available: bool, connected: string|null} */
    private function orcid(IndividualProfile $profile): array
    {
        return [
            'available' => $this->orcid->isEnabled(),
            'connected' => ProfileLink::query()->where('user_id', $profile->user_id)->where('type', 'orcid')->where('status', 'verified')->value('value'),
        ];
    }
}
