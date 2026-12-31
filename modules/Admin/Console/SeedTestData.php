<?php

namespace Modules\Admin\Console;

use Illuminate\Auth\Events\Verified;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\Collaborations;
use Modules\Organizations\Actions\ProposeOrganization;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ResearchInterest;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Verification\Actions\RepresentativeConfirmation;
use Modules\Verification\Actions\SubmitClaim;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationRequest;
use RuntimeException;

/**
 * Made-up members and organizations for trying out staging. Everything is
 * marked "Test" and is_demo. Never part of a deploy, never in production, and
 * no test account gets a staff role. Safe to run again: it adds what is
 * missing and gives all test accounts a new password.
 */
class SeedTestData extends Command
{
    public const ENVIRONMENTS = ['local', 'testing', 'staging'];

    /** Reserved by RFC 2606, so mail to these addresses can never reach anyone. */
    public const DOMAIN = 'example.test';

    protected $signature = 'staging:test-data';

    protected $description = 'Add made-up test members and organizations (never in production) and print their new password';

    /** @var array<string, array<string, mixed>> */
    private const MEMBERS = [
        'maya' => [
            'given' => 'Maya', 'family' => 'Okoro', 'role' => 'postdoctoral_researcher', 'country' => 'NL', 'city' => 'Leiden',
            'headline' => 'Researcher in coastal ecology', 'interests' => ['Coastal ecology', 'Salt marshes'],
            'open_to_review' => true,
            'shows' => 'Listed as a reviewer; full public profile, affiliation confirmed, degree waiting for staff review',
        ],
        'omar' => [
            'given' => 'Omar', 'family' => 'Lindqvist', 'role' => 'professor', 'country' => 'NL', 'city' => 'Leiden',
            'headline' => 'Professor of example studies', 'interests' => ['Research methods'],
            'open_to_review' => true, 'open_to_expert_requests' => true,
            'shows' => 'Listed as a reviewer and expert; owner of Test University of Examples',
        ],
        'ines' => [
            'given' => 'Ines', 'family' => 'Halvorsen', 'role' => 'research_scientist', 'country' => 'PT', 'city' => 'Porto',
            'headline' => 'Scientist and institute administrator', 'interests' => ['Materials science'],
            'shows' => 'Owner of Test Institute of Sample Science',
        ],
        'ravi' => [
            'given' => 'Ravi', 'family' => 'Castellan', 'role' => 'phd_scholar', 'country' => 'IN', 'city' => 'Pune',
            'headline' => 'Doctoral researcher in soil chemistry', 'interests' => ['Soil chemistry'],
            'shows' => 'Waiting for Omar to confirm the affiliation',
        ],
        'lena' => [
            'given' => 'Lena', 'family' => 'Abara', 'role' => 'graduate_student', 'country' => 'KE',
            'shows' => 'Almost empty profile',
        ],
        'tomas' => [
            'given' => 'Tomas', 'family' => 'Everly', 'role' => 'lecturer', 'country' => 'IE', 'city' => 'Cork', 'visibility' => 'members',
            'headline' => 'Lecturer in applied linguistics',
            'shows' => 'Profile for signed-in members only',
        ],
        'sana' => [
            'given' => 'Sana', 'family' => 'Whitlock', 'role' => 'librarian', 'country' => 'CA', 'visibility' => 'private',
            'headline' => 'Research librarian',
            'shows' => 'Private profile; proposed an organization that waits for staff',
        ],
        'kofi' => [
            'given' => 'Kofi', 'family' => 'Marchetti', 'role' => 'journal_editor', 'country' => 'GH', 'verified' => false,
            'shows' => 'E-mail not confirmed yet',
        ],
    ];

    public function handle(
        ProposeOrganization $propose,
        SubmitClaim $submitClaim,
        RepresentativeConfirmation $confirmation,
        ProfileCompleteness $completeness,
    ): int {
        // An allow-list: a missing or misspelled APP_ENV also refuses.
        if (! app()->environment(self::ENVIRONMENTS)) {
            $this->error('Refused: test data may only be added on '.implode(', ', self::ENVIRONMENTS).'.');

            return self::FAILURE;
        }

        $emails = array_map(self::email(...), array_keys(self::MEMBERS));
        if (User::withTrashed()->whereIn('email', $emails)->where('is_demo', false)->exists()) {
            $this->error('Refused: an ordinary account already uses one of the test addresses.');

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        $users = [];
        foreach (self::MEMBERS as $key => $data) {
            $users[$key] = $this->member($key, $data, $password);
        }

        $university = $this->organization($users['omar'], [
            'slug' => 'test-university-of-examples', 'official_name' => 'Test University of Examples', 'type' => 'university',
            'country_code' => 'NL', 'city' => 'Leiden', 'website_url' => 'https://university.example.test',
        ]);
        $this->organization($users['ines'], [
            'slug' => 'test-institute-of-sample-science', 'official_name' => 'Test Institute of Sample Science', 'type' => 'research_institute',
            'country_code' => 'PT', 'city' => 'Porto', 'website_url' => 'https://institute.example.test',
        ]);

        $this->affiliation($users['omar'], $university, 'Professor');
        $maya = $this->affiliation($users['maya'], $university, 'Postdoctoral researcher');
        $ravi = $this->affiliation($users['ravi'], $university, 'Doctoral researcher');

        if ($this->hasNoRequest($users['maya'], 'affiliation')) {
            $confirmation->confirm($university, $users['omar'], $confirmation->request($users['maya'], $maya->ulid));
        }
        if ($this->hasNoRequest($users['ravi'], 'affiliation')) {
            $confirmation->request($users['ravi'], $ravi->ulid);
        }

        $degree = AcademicQualification::query()->where('user_id', $users['maya']->id)->first()
            ?? tap((new AcademicQualification)->forceFill([
                'user_id' => $users['maya']->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD (Test)',
                'field_of_study' => 'Example ecology', 'institution_id' => $university->id, 'end_year' => 2024,
            ]))->save();
        if ($this->hasNoRequest($users['maya'], 'credential')) {
            $submitClaim->handle($users['maya'], ClaimType::Degree, $degree->ulid, 'Test request with a made-up document.', [$this->document()]);
        }

        if (! OrganizationClaim::query()->where('claimant_user_id', $users['sana']->id)->exists()) {
            $claim = $propose->handle($users['sana'], [
                'official_name' => 'Test Society for Pending Reviews', 'country_code' => 'CA', 'city' => 'Halifax',
                'organization_type_id' => $this->typeId('academic_society'), 'claimant_position' => 'Secretary', 'statement' => 'Test request.',
            ]);
            $claim->organization->update(['is_demo' => true]);
        }

        $this->collaboration($users['omar'], 'research', 'Test: partners for a survey of example methods', 'members', accepted: true);
        $post = CollaborationRequest::query()->where('user_id', $users['omar']->id)->orderBy('id')->first();
        if ($post !== null && $post->replies()->doesntExist()) {
            (new CollaborationReply(['message' => 'This is a test reply. I know the example methods and would like to join.']))
                ->forceFill(['collaboration_request_id' => $post->id, 'user_id' => $users['lena']->id, 'status' => 'sent', 'adult_confirmed_at' => now()])->save();
        }
        $this->collaboration($users['maya'], 'co_author', 'Test: co-author for a review of salt marsh studies', 'public', accepted: false);

        foreach ($users as $user) {
            $completeness->refresh(IndividualProfile::query()->where('user_id', $user->id)->firstOrFail());
        }

        $this->table(['Sign in with', 'Shows'], array_map(
            fn (string $key, array $data) => [self::email($key), $data['shows']], array_keys(self::MEMBERS), self::MEMBERS,
        ));
        $this->info('Password for all of them: '.$password);
        $this->line('It is shown only now. Run the command again for a new one.');

        return self::SUCCESS;
    }

    /** The first one is online, the other waits for a staff check. */
    private function collaboration(User $user, string $type, string $title, string $visibility, bool $accepted): void
    {
        if (CollaborationRequest::query()->where('user_id', $user->id)->exists()) {
            return;
        }
        $post = (new CollaborationRequest)->forceFill([
            'user_id' => $user->id, 'type' => $type, 'title' => $title, 'visibility' => $visibility, 'mode' => 'remote', 'adult_confirmed_at' => now(),
            'description' => 'This is a test request. The project is made up and exists only to try out the site before it opens.',
            'expertise' => 'Any example skill', 'status' => $accepted ? 'open' : 'pending',
            'published_at' => $accepted ? now() : null, 'expires_at' => $accepted ? now()->addDays(Collaborations::DAYS_OPEN) : null,
        ]);
        $post->save();
        $post->subjects()->sync(SubjectArea::query()->where('level', SubjectArea::FIELD)->orderBy('id')->limit(1)->pluck('id')->mapWithKeys(fn (int $id) => [$id => ['sort_order' => 0]])->all());
    }

    public static function email(string $key): string
    {
        return $key.'@'.self::DOMAIN;
    }

    /** @param array<string, mixed> $data */
    private function member(string $key, array $data, string $password): User
    {
        $user = User::withTrashed()->where('email', self::email($key))->first();
        if ($user) {
            if ($user->trashed()) {
                $user->restore();
            }
            $user->forceFill(['password' => $password])->save();
        } else {
            $user = DB::transaction(fn () => $this->register($key, $data, $password));
        }

        if ($data['verified'] ?? true) {
            $user->markEmailAsVerified();
            event(new Verified($user)); // issues the membership once
        }

        return $user->refresh();
    }

    /** @param array<string, mixed> $data */
    private function register(string $key, array $data, string $password): User
    {
        $family = $data['family'].' (Test)';
        $user = User::query()->create([
            'name' => $data['given'].' '.$family, 'email' => self::email($key), 'password' => $password,
            'status' => 'active', 'adult_attested_at' => now(), 'is_demo' => true,
        ]);
        $user->academicRoles()->attach(AcademicRole::query()->where('code', $data['role'])->firstOrFail()->id, ['is_primary' => true]);
        $user->preferences()->create(['open_to_review' => $data['open_to_review'] ?? false, 'open_to_expert_requests' => $data['open_to_expert_requests'] ?? false]);

        // Creates the profile and the pending membership, as for a real sign-up.
        IndividualRegistered::dispatch($user, $data['given'], $family, $data['country']);

        IndividualProfile::query()->where('user_id', $user->id)->firstOrFail()->update([
            'is_demo' => true,
            'visibility' => $data['visibility'] ?? 'public',
            'city' => $data['city'] ?? null,
            'headline' => $data['headline'] ?? null,
            'bio' => isset($data['headline'])
                ? 'This is a test profile. The person, the work and the organizations named here are made up, and exist only to try out the site before it opens.'
                : null,
        ]);

        foreach ($data['interests'] ?? [] as $i => $interest) {
            DB::table('profile_research_interests')->insert([
                'user_id' => $user->id, 'research_interest_id' => ResearchInterest::findOrCreateByName($interest)->id, 'sort_order' => $i,
            ]);
        }

        return $user;
    }

    /** @param array<string, mixed> $data */
    private function organization(User $owner, array $data): Organization
    {
        $type = $data['type'];
        unset($data['type']);

        $organization = DB::transaction(function () use ($owner, $data, $type) {
            $organization = Organization::query()->firstOrCreate(['slug' => $data['slug']], $data + [
                'organization_type_id' => $this->typeId($type), 'status' => 'active', 'created_via' => 'admin', 'is_demo' => true,
                'description' => 'A made-up organization for trying out the site.',
            ]);
            if (! $organization->is_demo) {
                throw new RuntimeException("An ordinary organization already uses the address {$data['slug']}.");
            }

            OrganizationClaim::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'claimant_user_id' => $owner->id],
                ['kind' => 'new', 'claimant_position' => 'Test representative', 'status' => 'approved', 'decision_reason' => 'Test data', 'decided_at' => now()],
            );
            $organization->representatives()->firstOrCreate(['user_id' => $owner->id], ['role' => 'owner', 'granted_via' => 'claim']);

            return $organization;
        });

        OrganizationApproved::dispatch($organization); // issues the membership once

        return $organization->refresh();
    }

    private function affiliation(User $user, Organization $organization, string $position): OrganizationAffiliation
    {
        return OrganizationAffiliation::query()->where('user_id', $user->id)->where('organization_id', $organization->id)->first()
            ?? tap((new OrganizationAffiliation)->forceFill([
                'user_id' => $user->id, 'organization_id' => $organization->id, 'position_title' => $position, 'is_current' => true,
            ]))->save();
    }

    private function hasNoRequest(User $user, string $kind): bool
    {
        return ! VerificationRequest::query()->where('requester_user_id', $user->id)->where('kind', $kind)->exists();
    }

    private function typeId(string $code): int
    {
        return OrganizationType::query()->where('code', $code)->firstOrFail()->id;
    }

    /** A drawn image that says what it is. */
    private function document(): UploadedFile
    {
        $image = imagecreatetruecolor(900, 600);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 245, 245, 245));
        imagestring($image, 5, 60, 60, 'TEST DOCUMENT - NOT A REAL DEGREE', (int) imagecolorallocate($image, 30, 30, 30));
        ob_start();
        imagepng($image);

        return UploadedFile::fake()->createWithContent('test-degree.png', (string) ob_get_clean());
    }
}
