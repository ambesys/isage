<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Membership\Models\PartnerKey;
use Modules\Membership\Services\PartnerKeyPart;
use Modules\Membership\Services\Supporters;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Services\Workspace;
use Modules\Platform\Services\Audit;

/** Lets every partner journal, on the same terms, check a member's discount code by hand or from its own website. */
class PartnerDiscountController
{
    public function __construct(private readonly Supporters $supporters) {}

    public function show(Request $request, Organization $organization, Workspace $workspace): Response
    {
        $this->allow($request, $organization);

        return Inertia::render('App/Org/DiscountCodes', [
            'workspace' => $workspace->frame($organization, $request->user()),
            'access' => ['exists' => ($key = PartnerKey::query()->firstWhere('organization_id', $organization->id)) !== null, 'used' => $key?->last_used_at?->toFormattedDateString()],
            'newKey' => session('partner_key'),
            'result' => session('partner_result'),
            'address' => route('api.partner-discount'),
        ]);
    }

    public function check(Request $request, Organization $organization): RedirectResponse
    {
        $this->allow($request, $organization);
        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];

        return back()->with('partner_result', $this->answer($organization->id, $code));
    }

    /** Makes a new key. An earlier one stops working. */
    public function key(Request $request, Organization $organization, Audit $audit): RedirectResponse
    {
        $this->allow($request, $organization);
        $key = 'pk_'.Str::random(48);
        PartnerKey::query()->updateOrCreate(['organization_id' => $organization->id], ['key_hash' => hash('sha256', $key), 'last_used_at' => null]);
        $audit->record('partner_key.created', $organization);

        return back()->with('partner_key', $key);
    }

    /** POST /api/v1/partner-discount, with the key as bearer token. */
    public function api(Request $request): JsonResponse
    {
        $key = PartnerKey::query()->firstWhere('key_hash', hash('sha256', (string) $request->bearerToken()));
        if ($key === null) {
            return response()->json(['message' => 'Unknown key.'], 401);
        }
        if ($this->discount($key->organization_id) === null) {
            return response()->json(['message' => 'This organization has no partner offer that is running.'], 403);
        }
        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $key->update(['last_used_at' => now()]);

        return response()->json($this->answer($key->organization_id, $code))->header('Cache-Control', 'no-store');
    }

    /** @return array{valid: bool, discount_percent: int} */
    private function answer(int $organizationId, string $code): array
    {
        $valid = $this->supporters->accepts($code);

        return ['valid' => $valid, 'discount_percent' => $valid ? (int) $this->discount($organizationId) : 0];
    }

    private function discount(int $organizationId): ?int
    {
        return PartnerOffer::query()->running()->where('organization_id', $organizationId)->value('discount_percent');
    }

    private function allow(Request $request, Organization $organization): void
    {
        abort_unless(PartnerKeyPart::allows($organization, $request->user()), 403);
    }
}
