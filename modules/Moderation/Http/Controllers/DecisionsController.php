<?php

namespace Modules\Moderation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Moderation\Actions\DecideCases;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Support\Reasons;

/** What staff decided about the signed-in member. Reports without a decision are not mentioned. */
class DecisionsController
{
    public function index(Request $request): Response
    {
        return Inertia::render('App/Settings/Decisions', [
            'decisions' => ModerationCase::query()->with('appeal')->where('user_id', $request->user()->id)
                ->where('status', 'closed')->where('outcome', '!=', 'none')->latest('decided_at')->latest('id')->get()
                ->map(fn (ModerationCase $c) => [
                    'id' => $c->ulid,
                    'outcome' => ModerationCase::OUTCOMES[(string) $c->outcome],
                    'reason' => Reasons::LABELS[(string) $c->reason],
                    'note' => $c->member_note,
                    'on' => $c->decided_at?->toFormattedDateString(),
                    'lifted' => $c->lifted_at?->toFormattedDateString(),
                    'can_appeal' => $c->stands() && $c->appeal === null,
                    'appeal' => $c->appeal ? ['status' => $c->appeal->status, 'statement' => $c->appeal->statement, 'note' => $c->appeal->note] : null,
                ]),
        ]);
    }

    public function appeal(Request $request, ModerationCase $case, DecideCases $cases): RedirectResponse
    {
        abort_unless($case->user_id === $request->user()->id && $case->status === 'closed' && $case->outcome !== 'none', 404);
        $data = $request->validate(['statement' => ['required', 'string', 'min:20', 'max:3000']]);
        $cases->appeal($case, $data['statement']);

        return redirect()->route('app.decisions')->with('success', 'We received your appeal and will tell you the result.');
    }
}
