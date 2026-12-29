<?php

namespace Modules\Profiles\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PrintableName;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Shared\Support\VisitorCountry;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Languages;

/** What the forms of the Basics tab need. The setup steps show the same forms. */
class BasicsForm
{
    public function __construct(private readonly ProfileEditor $editor, private readonly ProfilePublications $publications) {}

    /** @return array<string, mixed> */
    public function props(Request $request, IndividualProfile $profile): array
    {
        /** @var User $user */
        $user = $request->user();
        $user->load('academicRoles');

        return [
            'profile' => [
                ...$profile->only(['username', 'given_name', 'family_name', 'headline', 'bio', 'country_code', 'city', 'primary_language']),
                'photo_url' => $profile->photo?->url(),
            ],
            'suggestedCountry' => $profile->country_code === null ? VisitorCountry::guess($request) : null,
            'name' => $this->name($user),
            'roles' => [
                'selected' => $user->academicRoles->pluck('code'),
                'primary' => $user->primaryRole()?->code,
                'groups' => AcademicRole::groupedOptions(),
            ],
            'subjects' => ProfileSubjects::for($user->id)->map(fn (SubjectArea $s) => $s->option()),
            'suggestedSubjects' => $this->publications->subjects($user->id),
            'interests' => DB::table('profile_research_interests')
                ->join('research_interests', 'research_interests.id', '=', 'research_interest_id')
                ->where('user_id', $user->id)->orderBy('sort_order')->pluck('name'),
            'contact' => $this->editor->sections($profile, ['contact'])[0],
            'countries' => Countries::getNames(),
            'languages' => Languages::getNames(),
        ];
    }

    /** @return array<string, mixed> */
    private function name(User $user): array
    {
        $last = NameChange::query()->where('user_id', $user->id)->where('status', '!=', 'withdrawn')->latest('id')->first();

        return [
            'full' => $user->name,
            'latin' => $user->name_latin,
            'needs_latin' => $user->name_latin === null && ! PrintableName::check($user->name),
            'pending' => $last?->status === 'pending' ? ['name' => $last->fullName(), 'latin' => $last->name_latin, 'since' => $last->created_at->toFormattedDateString()] : null,
            'declined' => $last?->status === 'declined' ? ['name' => $last->fullName(), 'note' => $last->note] : null,
        ];
    }
}
