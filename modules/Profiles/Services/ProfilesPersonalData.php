<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Platform\Models\Media;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Support\ProfileSections;
use Modules\Shared\Contracts\PersonalDataContributor;

class ProfilesPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'profile';
    }

    public function export(int $userId): array
    {
        $profile = IndividualProfile::query()->with('sectionVisibility')->where('user_id', $userId)->first();
        if (! $profile) {
            return [];
        }

        $sections = [];
        foreach (array_keys(ProfileSections::items()) as $section) {
            $model = ProfileSections::model($section);
            $sections[$section] = $model::query()->where('user_id', $userId)->get()
                ->map(fn ($item) => collect($item->toArray())->except(['id', 'user_id', 'organization_id', 'institution_id'])->all())->all();
        }

        return [
            'profile' => collect($profile->toArray())->except(['id', 'user_id', 'photo_media_id', 'section_visibility'])->all(),
            'section_visibility' => $profile->sectionVisibility->pluck('visibility', 'section')->all(),
            'sections' => $sections,
            'profile_views_per_day' => DB::table('profile_views')->where('user_id', $userId)->orderBy('viewed_on')->get(['viewed_on', 'members', 'visitors'])->map(fn (object $day) => (array) $day)->all(),
            'subjects' => ProfileSubjects::for($userId)->pluck('name')->all(),
            'research_interests' => DB::table('profile_research_interests')
                ->join('research_interests', 'research_interests.id', '=', 'profile_research_interests.research_interest_id')
                ->where('user_id', $userId)->pluck('research_interests.name')->all(),
        ];
    }

    public function files(int $userId): array
    {
        $photo = IndividualProfile::query()->where('user_id', $userId)->first()?->photo;

        return $photo ? ['profile/photo.webp' => [$photo->disk, $photo->path]] : [];
    }

    public function anonymise(int $userId): void
    {
        foreach (array_keys(ProfileSections::items()) as $section) {
            $model = ProfileSections::model($section);
            $model::query()->where('user_id', $userId)->get()->each->delete(); // one by one, so that what depends on an entry hears about it
        }

        DB::table('profile_research_interests')->where('user_id', $userId)->delete();
        DB::table('profile_subjects')->where('user_id', $userId)->delete();
        DB::table('profile_views')->where('user_id', $userId)->delete();

        $profile = IndividualProfile::query()->where('user_id', $userId)->first();
        if ($profile) {
            $photo = $profile->photo;
            DB::table('slug_history')->where('sluggable_type', $profile->getMorphClass())->where('sluggable_id', $profile->id)->delete();
            $profile->forceDelete(); // a soft delete would keep the name and the biography
            if ($photo instanceof Media) {
                Storage::disk($photo->disk)->delete($photo->path);
                $photo->delete();
            }
        }
    }
}
