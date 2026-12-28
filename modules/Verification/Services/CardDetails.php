<?php

namespace Modules\Verification\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Shared\Enums\Visibility;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;

class CardDetails implements MemberCardDetails
{
    private const PHOTO_EDGE = 480;

    public function hasPhoto(int $userId): bool
    {
        return IndividualProfile::query()->where('user_id', $userId)->whereNotNull('photo_media_id')->exists();
    }

    public function profile(int $userId): ?array
    {
        $profile = IndividualProfile::query()->with('photo')->firstWhere('user_id', $userId);

        return $profile ? [
            'url' => $profile->publicUrl(),
            'visibility' => ($profile->hidden_at === null ? $profile->visibility : Visibility::Private)->value,
            'photo_url' => $profile->photo?->url(),
        ] : null;
    }

    public function photo(int $userId): ?string
    {
        $media = IndividualProfile::query()->with('photo')->where('user_id', $userId)->first()?->photo;
        $source = $media ? @imagecreatefromstring((string) Storage::disk($media->disk)->get($media->path)) : false;
        if ($source === false) {
            return null;
        }

        $edge = min(imagesx($source), imagesy($source));
        $square = imagecreatetruecolor(self::PHOTO_EDGE, self::PHOTO_EDGE);
        imagefill($square, 0, 0, 0xFFFFFF);
        // A little above the middle, where the face usually is.
        imagecopyresampled($square, $source, 0, 0, intdiv(imagesx($source) - $edge, 2), intdiv(imagesy($source) - $edge, 4), self::PHOTO_EDGE, self::PHOTO_EDGE, $edge, $edge);
        ob_start();
        imagejpeg($square, null, 88);

        return (string) ob_get_clean();
    }

    public function affiliations(int $userId): array
    {
        $claims = VerificationClaim::query()->approvedNow()->with(['claimable', 'events'])
            ->whereIn('claim_type', [ClaimType::Affiliation, ClaimType::EmailDomain])
            ->whereHas('request', fn ($q) => $q->where('subject_type', 'user')->where('subject_id', $userId))
            ->latest('approved_at')->get()
            ->sortBy(fn (VerificationClaim $claim) => $claim->claim_type === ClaimType::EmailDomain); // a checked affiliation says more than an address

        $rows = [];
        foreach ($claims as $claim) {
            $item = $claim->claimable;
            if (! $item instanceof OrganizationAffiliation || ! $item->is_current || isset($rows[$item->id])) {
                continue;
            }
            $name = Organization::query()->whereKey($item->organization_id)->value('official_name') ?? $item->organization_name_text;
            if (filled($name)) {
                $rows[$item->id] = ['organization' => (string) $name, 'checked' => Str::ucfirst(Str::after($claim->badge(), 'Affiliation confirmed · ')), 'email_only' => $claim->claim_type === ClaimType::EmailDomain];
            }
        }

        return array_values($rows);
    }
}
