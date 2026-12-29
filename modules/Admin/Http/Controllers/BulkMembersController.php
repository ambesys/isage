<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\AccountDeletion;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Moderation\Actions\DecideCases;
use Modules\Platform\Services\Audit;

/**
 * One action for the members ticked in the list. Every member goes through the
 * same rules, message and audit entry as on their own page. A member the rules
 * protect is skipped and named; the others still go through.
 */
class BulkMembersController
{
    public const MAX = 25; // one page of the list

    public function __construct(private readonly DecideCases $cases, private readonly AccountDeletion $deletion, private readonly Audit $audit) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $staff = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(self::actionsFor($staff))],
            'members' => ['required', 'array', 'max:'.self::MAX],
            'members.*' => ['string', 'distinct', 'size:26'],
            'reason' => [Rule::requiredIf(in_array($request->input('action'), ['suspend', 'restore', 'delete'], true)), 'nullable', 'string', 'min:5', 'max:1000'],
            'confirm' => [Rule::excludeIf(! in_array($request->input('action'), ['delete', 'spam'], true)), 'accepted'],
        ]);

        $members = User::query()->whereIn('ulid', $data['members'])->orderBy('id')->get();
        $skipped = [];
        foreach ($members as $member) {
            try {
                $this->apply($data['action'], $member, $staff, (string) ($data['reason'] ?? ''));
            } catch (ValidationException $e) {
                $skipped[] = $member->name.': '.collect($e->errors())->flatten()->first();
            }
        }

        $done = $members->count() - count($skipped);
        $gone = count($data['members']) - $members->count();
        $response = back();
        if ($done > 0) {
            $response->with('success', trans_choice([
                'suspend' => '{1} 1 account suspended.|[2,*] :count accounts suspended.',
                'restore' => '{1} 1 account restored.|[2,*] :count accounts restored.',
                'remind' => '{1} 1 verification e-mail sent again.|[2,*] :count verification e-mails sent again.',
                'delete' => '{1} 1 account is scheduled for deletion.|[2,*] :count accounts are scheduled for deletion.',
                'spam' => '{1} 1 account deleted.|[2,*] :count accounts deleted.',
                'keep' => '{1} 1 deletion cancelled.|[2,*] :count deletions cancelled.',
            ][$data['action']], $done));
        }
        if ($skipped !== [] || $gone > 0) {
            $response->with('warning', 'Not changed: '.implode(' ', $skipped).($gone > 0 ? " {$gone} no longer exist." : ''));
        }

        return $response;
    }

    /** @return list<string> */
    public static function actionsFor(User $staff): array
    {
        return [
            ...($staff->can('members.suspend') ? ['suspend', 'restore'] : []),
            ...($staff->can('members.view_private_fields') ? ['remind'] : []),
            ...($staff->hasRole('super_admin') ? ['delete', 'spam', 'keep'] : []),
        ];
    }

    private function apply(string $action, User $member, User $staff, string $reason): void
    {
        match ($action) {
            'suspend' => $this->cases->suspend($member, $staff, $reason),
            'restore' => $this->cases->restore($member, $staff, $reason),
            'remind' => $this->remind($member, $staff),
            'delete' => $this->deletion->request($member, $reason, $staff),
            'spam' => $this->deletion->spam($member, $staff),
            'keep' => $this->deletion->cancel($member, $staff),
            default => abort(422),
        };
    }

    private function remind(User $member, User $staff): void
    {
        if ($member->hasVerifiedEmail() || $member->status !== AccountStatus::Active) {
            throw ValidationException::withMessages(['status' => $member->hasVerifiedEmail() ? 'The e-mail address is already verified.' : 'This account is not active.']);
        }
        $member->sendEmailVerificationNotification();
        $this->audit->record('user.verification_resent', $member, [], $staff->id, 'admin');
    }
}
