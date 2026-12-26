<?php

namespace Modules\Organizations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClaimOrganizationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'organization' => ['required', 'array'],
            'organization.ulid' => ['nullable', 'required_without:organization.ror_id', 'string', 'size:26'],
            'organization.ror_id' => ['nullable', 'string', 'max:64'],
        ] + OrganizationRequest::authorityRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organization.ulid.required_without' => 'Choose the organization from the list. If it is not there, register it as a new one.',
            'authority_confirmed.accepted' => 'Please confirm you are authorised to represent this organization.',
        ];
    }
}
