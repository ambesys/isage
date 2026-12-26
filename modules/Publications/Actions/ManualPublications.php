<?php

namespace Modules\Publications\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Platform\Services\Audit;
use Modules\Publications\Events\PublicationRewritten;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationAuthor;
use Modules\Publications\Models\PublicationClaim;

/**
 * Publications without a DOI. The member types the details, so the record
 * belongs to that member alone: nobody else can list it or change it.
 * Co-authors are names as printed, never members or profiles.
 */
class ManualPublications
{
    public function __construct(private readonly Audit $audit) {}

    /** @param array<string, mixed> $data validated input */
    public function add(User $user, array $data): PublicationClaim
    {
        if (PublicationClaim::query()->where('user_id', $user->id)->count() >= ManagePublications::MAX_PER_MEMBER) {
            throw ValidationException::withMessages(['title' => 'You have reached the limit of '.ManagePublications::MAX_PER_MEMBER.' publications.']);
        }

        return DB::transaction(function () use ($user, $data): PublicationClaim {
            User::query()->lockForUpdate()->findOrFail($user->id); // two clicks must not make two entries
            $this->refuseDuplicate($user, $data);

            $publication = Publication::query()->create($this->details($data));
            $this->writeAuthors($publication, $data['authors']);
            $claim = PublicationClaim::query()->create([
                'publication_id' => $publication->id, 'user_id' => $user->id,
                'publication_author_id' => $publication->authors()->where('position', $data['author'])->sole()->id,
            ]);
            $this->audit->record('publication.added', $publication, ['typed' => true, 'author' => $data['author']], $user->id);

            return $claim;
        });
    }

    /** @param array<string, mixed> $data validated input */
    public function change(User $user, PublicationClaim $claim, array $data): void
    {
        DB::transaction(function () use ($user, $claim, $data): void {
            $publication = Publication::query()->lockForUpdate()->findOrFail($claim->publication_id);
            $claim->refresh();
            if ($claim->status === 'confirmed') {
                throw ValidationException::withMessages(['title' => 'Our staff confirmed this publication as it is, so you cannot change it.']);
            }
            $this->refuseDuplicate($user, $data, $publication->id);

            $publication->update($this->details($data));
            $this->writeAuthors($publication, $data['authors']);
            $claim->update(['publication_author_id' => $publication->authors()->where('position', $data['author'])->sole()->id]);
            $publication->authors()->where('position', '>=', count($data['authors']))->delete();

            event(new PublicationRewritten($claim));
            $this->audit->record('publication.changed', $publication, ['author' => $data['author']], $user->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data): array
    {
        return collect($data)->except(['authors', 'author'])->all() + ['source' => Publication::TYPED, 'slug' => Publication::slugFor($data['title']), 'synced_at' => now()];
    }

    /** @param array<int, string> $names */
    private function writeAuthors(Publication $publication, array $names): void
    {
        foreach ($names as $position => $name) {
            PublicationAuthor::query()->updateOrCreate(['publication_id' => $publication->id, 'position' => $position], ['name' => $name]);
        }
    }

    /** @param array<string, mixed> $data */
    private function refuseDuplicate(User $user, array $data, ?int $except = null): void
    {
        $exists = Publication::query()->whereRelation('claims', 'user_id', $user->id)->where('title', $data['title'])->where('type', $data['type'])->where('year', $data['year'])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['title' => 'A publication with this title, type and year is already on your profile.']);
        }
    }
}
