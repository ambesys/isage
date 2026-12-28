<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Actions\ManageRepresentatives;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Events\OrganizationTypeChanged;
use Modules\Organizations\Http\Requests\OrganizationRequest;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationDepartment;
use Modules\Organizations\Models\OrganizationInvitation;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\DecideRorProposal;
use Modules\Organizations\Ror\RorFields;
use Modules\Organizations\Services\Workspace;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\ImageUploader;
use Symfony\Component\Intl\Countries;

/**
 * Organization workspace for authorised representatives (/app/org/{ulid}).
 */
class WorkspaceController
{
    public function __construct(private readonly Workspace $workspace) {}

    /** Tab "Overview". */
    public function show(Request $request, Organization $organization): Response
    {
        Gate::authorize('workspace', $organization);
        $ror = Gate::allows('update', $organization) ? $this->workspace->rorProposal($organization) : null;

        return $this->page('Overview', $request, $organization, [
            'summary' => [
                'logo_url' => $organization->logo?->url(),
                'website_url' => $organization->website_url,
                'has_description' => trim((string) $organization->description) !== '',
                'departments' => $organization->departments()->count(),
                'identifiers' => $organization->identifiers()->count(),
            ],
            'rorFields' => $ror ? array_column(RorFields::describe($ror->changes), 'label') : [],
            'representatives' => $this->workspace->roleCounts($organization),
            'others' => $this->workspace->others($organization, $request->user()),
            'parts' => $this->workspace->data($organization, $request->user()),
        ]);
    }

    /** Tab "Edit page", or "Page details" for viewers. */
    public function edit(Request $request, Organization $organization): Response
    {
        Gate::authorize('workspace', $organization);
        $organization->load(['logo', 'departments']);

        return $this->page('Edit', $request, $organization, [
            'organization' => [
                ...$organization->only(['official_name', 'short_name', 'organization_type_id', 'description', 'country_code', 'region', 'city', 'website_url', 'public_email', 'address', 'established_year']),
                'logo_url' => $organization->logo?->url(),
            ],
            'identifiers' => $this->identifiers($organization),
            'departments' => $organization->departments->map(fn (OrganizationDepartment $d) => $d->only(['ulid', 'kind', 'name', 'description'])),
            'types' => OrganizationType::query()->orderBy('sort_order')->get(['id', 'name']),
            'countries' => Countries::getNames(),
            'departmentKinds' => OrganizationDepartment::KINDS,
        ]);
    }

    public function representatives(Request $request, Organization $organization): Response
    {
        Gate::authorize('workspace', $organization);
        $canManage = Gate::allows('manageRepresentatives', $organization);

        return $this->page('Representatives', $request, $organization, [
            'representatives' => $organization->representatives()->with('user')->get()->map(fn (OrganizationMember $m) => [
                'id' => $m->id, 'name' => $m->user->name, 'role' => $m->role, 'is_me' => $m->user_id === $request->user()->id,
            ]),
            'invitations' => $canManage
                ? $organization->invitations()->pending()->latest('id')->get()->map(fn (OrganizationInvitation $i) => [
                    'ulid' => $i->ulid, 'email' => $i->email_enc, 'role' => $i->role, 'expires_at' => $i->expires_at->toFormattedDateString(),
                ])
                : [],
            'canManage' => $canManage,
            'roles' => array_map(fn (OrgRole $r) => ['value' => $r->value, 'label' => $r->label()], OrgRole::cases()),
        ]);
    }

    public function ror(Request $request, Organization $organization): Response
    {
        Gate::authorize('workspace', $organization);
        Gate::authorize('update', $organization);
        $proposal = $this->workspace->rorProposal($organization);

        return $this->page('Ror', $request, $organization, [
            'rorUpdate' => $proposal === null ? null : ['ulid' => $proposal->ulid, 'fields' => RorFields::describe($proposal->changes)],
            'hasRor' => $organization->identifiers()->where('type', 'ror')->exists(),
        ]);
    }

    public function settings(Request $request, Organization $organization): Response
    {
        Gate::authorize('workspace', $organization);
        $me = $organization->representatives()->where('user_id', $request->user()->id)->firstOrFail();

        return $this->page('Settings', $request, $organization, [
            'memberId' => $me->id,
            'onlyOwner' => $me->role === OrgRole::Owner->value && ($this->workspace->roleCounts($organization)[OrgRole::Owner->value] ?? 0) === 1,
            'parts' => $this->workspace->data($organization, $request->user()),
        ]);
    }

    /** @param array<string, mixed> $props */
    private function page(string $page, Request $request, Organization $organization, array $props): Response
    {
        return Inertia::render('App/Org/'.$page, ['workspace' => $this->workspace->frame($organization, $request->user())] + $props);
    }

    public function update(OrganizationRequest $request, Organization $organization, Audit $audit): RedirectResponse
    {
        Gate::authorize('update', $organization);

        $before = $organization->only(array_keys($request->validated()));
        $organization->update($request->validated());
        $audit->record('organization.updated', $organization, ['fields' => array_keys(array_diff_assoc(array_map('strval', $request->validated()), array_map('strval', $before)))]);

        if ($organization->wasChanged('organization_type_id')) {
            OrganizationTypeChanged::dispatch($organization->fresh());
        }

        return back()->with('success', 'Organization details saved.');
    }

    public function decideRorUpdate(Request $request, Organization $organization, RorUpdateProposal $proposal, DecideRorProposal $decide): RedirectResponse
    {
        Gate::authorize('update', $organization);
        abort_unless($proposal->organization_id === $organization->id && $proposal->audience === 'representative' && $proposal->kind === 'fields', 404);
        $data = $request->validate(['accept' => ['present', 'array'], 'accept.*' => [Rule::in(array_keys($proposal->changes))]]);

        $decide->fields($proposal, $request->user(), $data['accept']);

        return back()->with('success', $data['accept'] === [] ? 'Your current details were kept.' : 'The chosen details were updated from ROR.');
    }

    /** @return array<string, mixed> */
    private function identifiers(Organization $organization): array
    {
        $all = IdentifierTypes::organization();
        $allowed = IdentifierTypes::organization($organization->type->code);
        $list = $organization->identifiers()->get();

        return [
            'items' => $list->map(fn (LinkedIdentifier $i) => [
                'ulid' => $i->ulid,
                'label' => $all->labels()[$i->type] ?? $i->type,
                'value' => $i->value,
                // A competing claim looks like any other that waits for staff.
                'state' => match (true) {
                    $i->status === 'staff_reviewed' || $i->status === 'verified' => 'Checked by our staff',
                    $i->status === 'imported' => 'From ROR',
                    $i->status === 'rejected' => 'Not accepted: '.$i->review_note,
                    in_array($i->type, $all->exclusive(), true) => 'Waiting for a staff check',
                    default => 'Self-reported',
                },
                'removable' => ! ($i->type === 'ror' && $i->exclusive_key !== null),
            ]),
            'types' => (object) array_diff_key($allowed->labels(), $list->pluck('type', 'type')->all()),
            'examples' => $allowed->examples(),
        ];
    }

    public function uploadLogo(Request $request, Organization $organization, ImageUploader $uploader): RedirectResponse
    {
        Gate::authorize('update', $organization);
        $request->validate(['logo' => ImageUploader::rules()]);

        $old = $organization->logo;
        $media = $uploader->store($request->file('logo'), 'organizations/logos', $request->user()->id, 600, 'Logo of '.$organization->official_name);
        $organization->update(['logo_media_id' => $media->id]);
        $uploader->delete($old);

        return back()->with('success', 'Logo updated.');
    }

    public function storeDepartment(Request $request, Organization $organization): RedirectResponse
    {
        Gate::authorize('update', $organization);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(OrganizationDepartment::KINDS))],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $base = Str::slug($data['name']) ?: 'unit';
        $slug = $base;
        $n = 2;
        while ($organization->departments()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        $organization->departments()->create([...$data, 'slug' => $slug]);

        return back()->with('success', 'Unit added.');
    }

    public function destroyDepartment(Organization $organization, OrganizationDepartment $department): RedirectResponse
    {
        Gate::authorize('update', $organization);
        abort_unless($department->organization_id === $organization->id, 404);
        $department->delete();

        return back()->with('success', 'Unit removed.');
    }

    public function storeRepresentative(Request $request, Organization $organization, ManageRepresentatives $reps): RedirectResponse
    {
        Gate::authorize('manageRepresentatives', $organization);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', Rule::enum(OrgRole::class)],
        ]);

        $reps->invite($organization, $request->user(), $data['email'], OrgRole::from($data['role']));

        return back()->with('success', 'Invitation sent. They become a representative once they accept.');
    }

    public function revokeInvitation(Request $request, Organization $organization, OrganizationInvitation $invitation, ManageRepresentatives $reps): RedirectResponse
    {
        Gate::authorize('manageRepresentatives', $organization);
        $reps->revoke($organization, $request->user(), $invitation);

        return back()->with('success', 'Invitation withdrawn.');
    }

    public function destroyRepresentative(Request $request, Organization $organization, OrganizationMember $member, ManageRepresentatives $reps): RedirectResponse
    {
        abort_unless($member->organization_id === $organization->id, 404);
        $isSelf = $member->user_id === $request->user()->id;
        if (! $isSelf) {
            Gate::authorize('manageRepresentatives', $organization);
        }

        $reps->remove($organization, $request->user(), $member);

        return $isSelf
            ? redirect()->route('app.organizations.index')->with('success', 'You are no longer a representative of this organization.')
            : back()->with('success', 'Representative removed.');
    }
}
