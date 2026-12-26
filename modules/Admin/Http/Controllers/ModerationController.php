<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Moderation\Actions\DecideCases;
use Modules\Moderation\Models\ContentReport;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Support\Reasons;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/** Members who were reported, and their appeals. */
class ModerationController
{
    private const NOTE = ['required', 'string', 'min:10', 'max:1000'];

    public function __construct(private readonly DecideCases $cases) {}

    public function index(Request $request): Response
    {
        $staff = $request->user();
        $show = in_array($request->query('show'), ['appeals', 'closed'], true) ? $request->query('show') : 'open';

        return Inertia::render('Admin/Moderation/Index', [
            'show' => $show,
            'counts' => [
                'open' => ModerationCase::query()->for($staff)->where('status', 'open')->count(),
                'appeals' => ModerationCase::query()->for($staff)->whereHas('appeal', fn ($q) => $q->where('status', 'open'))->count(),
            ],
            'cases' => ModerationCase::query()->for($staff)->with(['user', 'reports'])
                ->when($show === 'open', fn ($q) => $q->where('status', 'open')->orderByDesc('is_urgent')->orderBy('id'))
                ->when($show === 'appeals', fn ($q) => $q->whereHas('appeal', fn ($a) => $a->where('status', 'open'))->orderBy('decided_at'))
                ->when($show === 'closed', fn ($q) => $q->where('status', 'closed')->orderByDesc('decided_at')->orderByDesc('id'))
                ->paginate(25)->withQueryString()
                ->through(fn (ModerationCase $c) => [
                    'id' => $c->ulid,
                    'name' => $c->user->name,
                    'urgent' => $c->is_urgent && $c->status === 'open',
                    'reasons' => $c->reports->map(fn (ContentReport $r) => Reasons::LABELS[$r->reason])->unique()->values(),
                    'reports' => $c->reports->count(),
                    'since' => $c->created_at->toFormattedDateString(),
                    'outcome' => $c->outcome ? ModerationCase::OUTCOMES[$c->outcome].($c->lifted_at ? ' (taken back)' : '') : null,
                ]),
        ]);
    }

    public function show(Request $request, ModerationCase $case, ProfileVisibility $visibility): Response
    {
        $staff = $this->staff($request, $case);
        $case->load(['user', 'decider', 'appeal', 'reports.reporter']);
        $profile = IndividualProfile::query()->with(['user', 'sectionVisibility'])->where('user_id', $case->user_id)->first();
        $act = $staff->can('moderation.act');

        return Inertia::render('Admin/Moderation/Show', [
            'record' => [
                'id' => $case->ulid,
                'open' => $case->status === 'open',
                'urgent' => $case->is_urgent,
                'outcome' => $case->outcome ? ModerationCase::OUTCOMES[$case->outcome] : null,
                'reason' => $case->reason ? Reasons::LABELS[$case->reason] : null,
                'member_note' => $case->member_note,
                'internal_note' => $case->internal_note,
                'decided' => $case->decided_at ? $case->decided_at->toFormattedDateString().' by '.($case->decider->name ?? 'a former colleague') : null,
                'lifted' => $case->lifted_at?->toFormattedDateString(),
                'appeal' => $case->appeal ? ['status' => $case->appeal->status, 'statement' => $case->appeal->statement, 'note' => $case->appeal->note, 'on' => $case->appeal->created_at->toFormattedDateString()] : null,
            ],
            'member' => [
                'ulid' => $case->user->ulid,
                'name' => $profile->display_name ?? $case->user->name,
                'headline' => $profile?->headline,
                // Only what other members may see. Hiding the profile does not change this for staff.
                'about' => $profile && $visibility->canViewEntry(new ViewerContext(false, true, false), $profile->visibilityFor('about')) ? $profile->bio : null,
                'status' => $case->user->status->label(),
                'joined' => $case->user->created_at->toFormattedDateString(),
                'url' => $profile && $visibility->canViewProfile(ViewerContext::for($staff, $profile), $profile) ? $profile->publicUrl() : null,
            ],
            'reports' => $case->reports->map(fn (ContentReport $r) => [
                'id' => $r->id, 'reason' => Reasons::LABELS[$r->reason], 'details' => $r->details, 'from' => $r->reporter->name ?? 'A former member', 'on' => $r->created_at->toFormattedDateString(), 'saw' => $r->snapshot,
            ]),
            'earlier' => ModerationCase::query()->where('user_id', $case->user_id)->whereKeyNot($case->id)->where('status', 'closed')->latest('id')->limit(10)->get()
                ->map(fn (ModerationCase $c) => ['id' => $c->ulid, 'outcome' => ModerationCase::OUTCOMES[(string) $c->outcome].($c->lifted_at ? ' (taken back)' : ''), 'on' => $c->decided_at?->toFormattedDateString()]),
            'reasons' => Reasons::options(),
            'conflict' => $case->appeal?->status === 'open' ? $this->cases->appealConflict($case, $staff) : $this->cases->conflict($case, $staff),
            'can' => [
                'decide' => $act && $case->status === 'open',
                'suspend' => $staff->can('members.suspend'),
                'lift' => $act && $case->stands() && $case->appeal?->status !== 'open' && ($case->outcome !== 'suspend' || $staff->can('members.suspend')),
                'appeal' => $staff->can('moderation.decide_appeals') && $case->appeal?->status === 'open',
            ],
        ]);
    }

    public function decide(Request $request, ModerationCase $case): RedirectResponse
    {
        $staff = $this->staff($request, $case);
        $acts = $request->input('outcome') !== 'none';
        $data = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(ModerationCase::OUTCOMES))],
            'reason' => ['exclude_if:outcome,none', 'required', Rule::in(array_keys(Reasons::LABELS))],
            'member_note' => $acts ? self::NOTE : ['exclude'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ], ['outcome.required' => 'Choose what to do.', 'reason.required' => 'Choose a reason.', 'member_note.required' => 'Explain the decision to the member.']);
        $this->cases->decide($case, $staff, $data['outcome'], $data['reason'] ?? null, $data['member_note'] ?? null, $data['internal_note'] ?? null);

        return redirect()->route('admin.moderation.index')->with('success', $acts ? 'Case closed. The member and everyone who reported them have been told.' : 'Case closed without action. Everyone who sent a report has been told.');
    }

    public function lift(Request $request, ModerationCase $case): RedirectResponse
    {
        $this->cases->lift($case, $this->staff($request, $case), $request->validate(['note' => self::NOTE])['note']);

        return back()->with('success', 'Decision taken back. The member has been told.');
    }

    public function appeal(Request $request, ModerationCase $case): RedirectResponse
    {
        $staff = $this->staff($request, $case);
        $data = $request->validate(['accept' => ['required', 'boolean'], 'note' => self::NOTE]);
        $this->cases->decideAppeal($case, $staff, (bool) $data['accept'], $data['note']);

        return redirect()->route('admin.moderation.index')->with('success', 'Appeal decided. The member has been told.');
    }

    private function staff(Request $request, ModerationCase $case): User
    {
        abort_if($case->user_id === $request->user()->id, 404);

        return $request->user();
    }
}
