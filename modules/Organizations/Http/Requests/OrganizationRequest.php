<?php

namespace Modules\Organizations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Organizations\Models\Organization;
use Symfony\Component\Intl\Countries;

/**
 * Organization details — shared by the proposal form and the workspace editor.
 */
class OrganizationRequest extends FormRequest
{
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
            'official_name' => ['required', 'string', 'min:3', 'max:300'],
            'short_name' => ['nullable', 'string', 'max:100'],
            'organization_type_id' => ['required', 'integer', Rule::exists('organization_types', 'id')],
            'description' => ['nullable', 'string', 'max:5000'],
            'country_code' => ['required', 'string', Rule::in(Countries::getCountryCodes())],
            'region' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'public_email' => ['nullable', 'email:rfc', 'max:254'],
            'address' => ['nullable', 'string', 'max:500'],
            'established_year' => ['nullable', 'integer', 'min:1000', 'max:'.now()->year],
        ];

        if ($this->routeIs('app.organizations.store')) {
            $rules += self::authorityRules();
        }

        return $rules;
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

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['authority_confirmed.accepted' => 'Please confirm you are authorised to represent this organization.'];
    }
}
