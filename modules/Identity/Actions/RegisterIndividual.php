<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Modules\Identity\Contracts\SignUpProof;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Identity\Rules\PasswordRules;
use Modules\Identity\Support\PersonTitle;
use Modules\Platform\Pages\PageTexts;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\BotProtection;
use Symfony\Component\Intl\Countries;

/**
 * Individual registration (PRD 4.1/4.2). Collects only essentials; the
 * academic profile is completed progressively after e-mail verification.
 * Fortify fires the Registered event afterwards, which sends the verification
 * e-mail and lets the Profiles module create the profile.
 */
class RegisterIndividual implements CreatesNewUsers
{
    public function __construct(
        private readonly BotProtection $bots,
        private readonly Audit $audit,
        private readonly PageTexts $pages,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        if ($this->bots->caught(request())) {
            throw ValidationException::withMessages(['email' => 'We could not confirm you are human. Please try again.']);
        }
        if (! $this->bots->passes(request())) {
            throw ValidationException::withMessages([BotProtection::ANSWER_FIELD => BotProtection::message()]);
        }

        // Whoever just signed in with Google or ORCID can go on using that, and set a password later.
        $needsPassword = filled($input['password'] ?? null)
            || ! collect(app()->tagged('sign-up-proofs'))->contains(fn (SignUpProof $proof) => $proof->isProven(request()));

        $roleCodes = AcademicRole::query()->active()->pluck('code')->all();

        // The form asks for one main role first. The others are optional.
        if (is_string($input['primary_role'] ?? null) && $input['primary_role'] !== '' && is_array($input['roles'] ?? [])) {
            $input['roles'] = array_values(array_unique([$input['primary_role'], ...($input['roles'] ?? [])], SORT_REGULAR));
        }

        $data = Validator::make($input, [
            'title' => ['nullable', 'string', Rule::in(PersonTitle::OPTIONS)],
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique(User::class, 'email'), function (string $attribute, mixed $value, callable $fail): void {
                // Its owner just changed to another address and can still go back.
                if (is_string($value) && EmailChange::reserves($value)) {
                    $fail(__('validation.unique', ['attribute' => 'email']));
                }
            }],
            ...($needsPassword ? ['password' => PasswordRules::rules(twice: false)] : []),
            'country_code' => ['required', 'string', Rule::in(Countries::getCountryCodes())],
            'roles' => ['required', 'array', 'min:1', 'max:10'],
            'roles.*' => ['string', 'distinct', Rule::in($roleCodes)],
            'primary_role' => ['required', 'string', 'in_array:roles.*'],
            'age_confirmed' => ['accepted'],
            'terms' => ['accepted'],
        ], [
            'age_confirmed.accepted' => 'You must be at least '.settings('policy.min_age').' years old to register.',
            'terms.accepted' => 'Please accept the Terms of Service and Privacy Policy.',
            'primary_role.in_array' => 'Your primary role must be one of the roles you selected.',
        ])->validate();

        return DB::transaction(function () use ($data, $needsPassword) {
            $person = PersonTitle::split($data['given_name'], $data['family_name'] ?? null);
            $name = trim($person['given'].' '.$person['family']);
            $ip = request()->ip();

            $user = User::query()->create([
                'name' => $name,
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'] ?? Str::random(64),
                'status' => 'active',
                'adult_attested_at' => now(),
                'registration_ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            ]);

            $user->forceFill(['has_password' => $needsPassword])->save();

            $roles = AcademicRole::query()->whereIn('code', $data['roles'])->get();
            $user->academicRoles()->sync($roles->mapWithKeys(fn (AcademicRole $role) => [
                $role->id => ['is_primary' => $role->code === $data['primary_role']],
            ])->all());

            $user->preferences()->create([]);

            UserConsent::record($user->id, 'terms', true, $this->pages->policyVersion('terms'));
            UserConsent::record($user->id, 'privacy', true, $this->pages->policyVersion('privacy'));
            UserConsent::record($user->id, 'age_attestation', true, (string) settings('policy.min_age'));

            $this->audit->record('user.registered', $user, ['roles' => $data['roles']], $user->id);

            // Synchronous listeners (Profiles module) run inside this transaction,
            // so account and profile are created atomically.
            IndividualRegistered::dispatch($user, $person['given'], $person['family'], $data['country_code'], $data['title'] ?? $person['title']);

            return $user;
        });
    }
}
