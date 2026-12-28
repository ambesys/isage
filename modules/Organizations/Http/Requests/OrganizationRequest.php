<?php

namespace Modules\Organizations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Symfony\Component\Intl\Countries;

/**
 * Organization details — shared by the proposal form and the workspace editor.
 */
class OrganizationRequest extends FormRequest
{
    /** What our staff checked, and what badges on member profiles refer to. Only staff change it later. */
    public const IDENTITY = ['official_name', 'organization_type_id', 'country_code'];

    /** Numbers that can be given when registering. The others are added in the workspace. */
    private const REGISTRY_NUMBERS = ['issn_print', 'issn_online', 'lei'];

    /**
     * Authorise before validating, so outsiders get 403 instead of validation feedback.
     * Proposals (no organization in the route) are open to any active member.
     */
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return $organization instanceof Organization
            ? Gate::allows('update', $organization)
            : true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'short_name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'region' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'public_email' => ['nullable', 'email:rfc', 'max:254'],
            'address' => ['nullable', 'string', 'max:500'],
            'established_year' => ['nullable', 'integer', 'min:1000', 'max:'.now()->year],
        ];

        if ($this->routeIs('app.organizations.store')) {
            $rules += self::identityRules() + self::authorityRules() + [
                'identifiers' => ['nullable', 'array:'.implode(',', self::REGISTRY_NUMBERS)],
                'identifiers.*' => ['nullable', 'string', 'max:100'],
            ];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public static function identityRules(): array
    {
        return [
            'official_name' => ['required', 'string', 'min:3', 'max:300'],
            'organization_type_id' => ['required', 'integer', Rule::exists('organization_types', 'id')],
            'country_code' => ['required', 'string', Rule::in(Countries::getCountryCodes())],
        ];
    }

    /**
     * What a person states about themselves when asking to manage a page.
     *
     * @return array<string, mixed>
     */
    public static function authorityRules(): array
    {
        return [
            'claimant_position' => ['required', 'string', 'max:150'],
            'claimant_work_email' => ['nullable', 'email:rfc', 'max:254'],
            'statement' => ['nullable', 'string', 'max:2000'],
            'authority_confirmed' => ['accepted'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $numbers = array_filter((array) $this->input('identifiers'));
            if ($numbers === [] || $validator->errors()->isNotEmpty()) {
                return;
            }

            $types = IdentifierTypes::organization((string) OrganizationType::query()->whereKey($this->integer('organization_type_id'))->value('code'));
            $seen = [];
            foreach ($numbers as $type => $input) {
                $value = $types->normalise((string) $type, $input);
                if (! $types->has((string) $type)) {
                    $validator->errors()->add("identifiers.{$type}", 'This type of organization cannot have this number.');
                } elseif ($value === null) {
                    $validator->errors()->add("identifiers.{$type}", 'This does not look right. Please check it for typing mistakes.');
                } elseif (in_array($value, $seen, true)) {
                    $validator->errors()->add("identifiers.{$type}", 'The print and online ISSN are different numbers. Leave one empty if there is only one.');
                }
                $seen[] = $value;
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['authority_confirmed.accepted' => 'Please confirm you are authorised to represent this organization.'];
    }
}
