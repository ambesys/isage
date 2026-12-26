<?php

namespace Modules\Search\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Integrations\Models\SubjectArea;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Publications\Models\Publication;
use Modules\Search\Services\SearchVisibility;
use Modules\Search\Services\Topics;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Whether an address on this site shows a page to visitors. */
class Addresses
{
    public function __construct(private readonly SearchVisibility $visibility, private readonly Topics $topics) {}

    public function works(string $path): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create($path));
        } catch (HttpException) {
            return false;
        }

        return match ($route->getName()) {
            'organizations.show', 'organizations.people' => Organization::query()->public()->where('slug', $route->parameter('slug'))->exists(),
            'profiles.show' => $this->profile((string) $route->parameter('username')),
            'publications.show' => $this->publication((string) $route->parameter('address')),
            'topics.show' => ($subject = SubjectArea::query()->where('slug', $route->parameter('slug'))->first()) !== null && $this->topics->exists($subject),
            default => true,
        };
    }

    /**
     * Former addresses of organizations that no longer lead anywhere, because
     * the page they belong to is not public.
     *
     * @return array<int, string>
     */
    public function brokenFormer(int $limit): array
    {
        return DB::table('slug_history')->where('sluggable_type', (new Organization)->getMorphClass())
            ->whereNotIn('sluggable_id', Organization::query()->public()->select('id'))
            ->orderByDesc('id')->limit($limit)->pluck('old_slug')->map(fn (string $slug) => '/organization/'.$slug)->all();
    }

    private function profile(string $username): bool
    {
        $id = IndividualProfile::query()->where('username', $username)->value('user_id');

        return $id !== null && $this->visibility->visible(EntityType::PERSON, [(int) $id], Audience::EVERYONE)->isNotEmpty();
    }

    private function publication(string $address): bool
    {
        $id = Publication::query()->where('short_id', Str::before($address, '-'))->value('id');

        return $id !== null && $this->visibility->visible(EntityType::PUBLICATION, [(int) $id], Audience::EVERYONE)->isNotEmpty();
    }
}
