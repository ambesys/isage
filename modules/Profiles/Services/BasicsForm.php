<?php

namespace Modules\Profiles\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PersonTitle;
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
    public function __construct(private readonly ProfileEditor $editor, private readonly ProfilePublications $publications, private readonly ProfileInterests $interests) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', Rule::in(PersonTitle::OPTIONS)],
            'headline' => ['nullable', 'string', 'max:220'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'country_code' => ['nullable', Rule::in(Countries::getCountryCodes())],
            'city' => ['nullable', 'string', 'max:100'],
            'primary_language' => ['nullable', Rule::in(array_keys(Languages::getNames()))],
        ];
    }

    /** @return array<string, mixed> */
    public function props(Request $request, IndividualProfile $profile): array
    {
        /** @var User $user */
        $user = $request->user();
        $user->load('academicRoles');

        return [
            'profile' => [
                ...$profile->only(['username', 'title', 'given_name', 'family_name', 'headline', 'bio', 'country_code', 'city', 'primary_language']),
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
            'interests' => $this->interests->of($user->id),
            // Only for members who added some earlier, so that they can remove them.
            'contact' => ($contact = $this->editor->sections($profile, ['contact'])[0])['items'] === [] ? null : $contact,
            'titles' => PersonTitle::OPTIONS,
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
