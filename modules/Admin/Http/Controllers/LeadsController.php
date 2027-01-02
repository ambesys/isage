<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Leads\Console\PurgeLeads;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Services\Invitations;
use Modules\Leads\Services\LeadImporter;
use Modules\Leads\Services\LeadReader;
use Modules\Leads\Services\PersonalInvitations;
use Modules\Leads\Services\Suppressions;
use Modules\Platform\Services\Audit;

/** People we may invite. Only Super Administrators have leads.manage (Gate::before); no role holds it. */
class LeadsController
{
    /** People per page. The first is used when nothing is chosen; the last is also the most in one action. */
    public const PER_PAGE = [50, 100, 250, 500, 1000];

    /** What happened to an address, in the order shown. */
    private const RESULTS = [
        'added' => 'added', 'known' => 'already in the list', 'member' => 'already a member', 'repeated' => 'repeated', 'do_not_contact' => 'must not be contacted',
        'inactive' => 'unsubscribed, bounced or inactive', 'collected' => 'collected from web pages', 'invalid' => 'not a valid address', 'typo' => 'misspelt domain',
        'shared' => 'shared mailbox', 'europe' => 'in Europe, or country unknown', 'number' => 'starts with a number', 'throwaway' => 'throwaway address',
    ];

    public function index(Request $request, Invitations $invitations): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:190'], 'show' => ['nullable', Rule::in(['new', 'never', 'waiting', 'joined', 'no_mail'])], 'import' => ['nullable', 'string', 'size:26'], 'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE)]]);
        $q = trim($filters['q'] ?? '');
        $like = addcslashes($q, '%_\\').'%';

        $leads = Lead::query()->with(['import', 'addedBy', 'referrer'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('name', 'like', '%'.$like)->orWhere('email_domain', 'like', $like)))
            ->when($filters['import'] ?? null, fn ($query, $ulid) => $query->whereHas('import', fn ($i) => $i->where('ulid', $ulid)))
            ->when($filters['show'] ?? null, fn ($query, $show) => match ($show) {
                'no_mail' => $query->where('domain_check', 'no_mail'),
                'waiting' => $query->whereNotNull('invite_queued_at'),
                'never' => $query->whereIn('id', $invitations->neverInvited()->select('id')),
                default => $query->where('status', $show),
            })
            // Not joined first; then the fewest invitations, where one that waits counts as sent.
            // Newest first in each group: by the last invitation, or by the day added when there is none.
            ->orderByDesc('status')->orderByRaw('invites_sent + case when invite_queued_at is null then 0 else 1 end')
            ->orderByRaw('coalesce(invite_queued_at, last_invited_at, created_at) desc')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? self::PER_PAGE[0]))->withQueryString();
        $page = array_values($leads->pluck('ulid')->all());
        $eligible = $invitations->eligible()->whereIn('ulid', $page)->whereNull('invite_queued_at')->pluck('ulid')->flip();
        $accounts = User::query()->whereIn('email', $leads->pluck('email'))->pluck('email')->map(fn (string $e) => mb_strtolower($e))->flip();
        $leads->through(fn (Lead $l) => $l->only(['ulid', 'email', 'name', 'affiliation', 'country_code', 'status', 'domain_check']) + [
            'source' => $l->import?->label, 'added_by' => $l->addedBy?->name, 'referred_by' => $l->referrer?->name, 'added_at' => $l->created_at->toDateString(),
            'has_account' => $l->user_id !== null || $accounts->has($l->email), 'can_invite' => $eligible->has($l->ulid),
            'invites_sent' => $l->invites_sent, 'last_invited_at' => $l->last_invited_at?->toDateString(), 'waiting' => $l->invite_queued_at !== null, 'failed' => $l->invite_failed_at !== null,
        ]);

        return Inertia::render('Admin/Leads/Index', [
            'leads' => $leads,
            'filters' => $filters,
            'sizes' => self::PER_PAGE,
            'totals' => ['all' => Lead::query()->count(), 'joined' => Lead::query()->where('status', 'joined')->count(), 'after_invitation' => Lead::query()->where('status', 'joined')->where('invites_sent', '>', 0)->count(), 'no_mail' => Lead::query()->where('domain_check', 'no_mail')->count(), 'by_members' => app(PersonalInvitations::class)->joined()],
            'invitations' => ['missing' => $invitations->missing(), 'waiting' => Lead::query()->whereNotNull('invite_queued_at')->count(), 'never' => $invitations->neverInvited()->count(), 'per_day' => settings('invitations.per_day'), 'per_hour' => settings('invitations.per_hour'), 'max' => Invitations::MAX_PER_PERSON, 'days' => Invitations::DAYS_BETWEEN],
            'keepMonths' => PurgeLeads::KEEP_MONTHS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Leads/Import', [
            'imports' => LeadImport::query()->with('addedBy')->withCount(['leads', 'leads as joined_count' => fn ($q) => $q->where('status', 'joined')])->latest('id')->limit(20)->get()
                ->map(fn (LeadImport $i) => [
                    'ulid' => $i->ulid, 'label' => $i->label, 'basis' => (LeadImport::BASES + LeadImport::FORMER_BASES)[$i->basis] ?? $i->basis, 'added_by' => $i->addedBy?->name, 'at' => $i->created_at->toDateString(),
                    'result' => $this->describe($i->counts), 'left' => $i->getAttribute('leads_count'), 'joined' => $i->getAttribute('joined_count'),
                ]),
        ]);
    }

    public function store(Request $request, LeadReader $reader, LeadImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['file', 'text', 'single'])],
            'label' => ['nullable', 'string', 'min:3', 'max:120', 'not_regex:'.LeadImport::REFUSED_SOURCE],
            'confirmed' => ['accepted'],
            'file' => ['exclude_unless:method,file', 'required', 'file', 'extensions:csv,txt', 'mimetypes:text/plain,text/csv,application/csv', 'max:8192'],
            'text' => ['exclude_unless:method,text', 'required', 'string', 'max:500000'],
            'email' => ['exclude_unless:method,single', 'required', 'string', 'email:rfc', 'max:254'],
            'name' => ['exclude_unless:method,single', 'nullable', 'string', 'max:160'],
            'affiliation' => ['exclude_unless:method,single', 'nullable', 'string', 'max:190'],
        ], ['confirmed.accepted' => 'Please confirm this first.', 'not_regex' => 'Scraped or bought addresses are not allowed. Add only people who asked to hear from us.']);

        $rows = match ($data['method']) {
            'file' => $reader->file($request->file('file')->getRealPath()),
            'text' => $reader->text($data['text']),
            default => [['email' => $data['email'], 'name' => $data['name'] ?? '', 'affiliation' => $data['affiliation'] ?? '']],
        };
        set_time_limit(120);
        $import = $importer->import($rows, $data['label'] ?? LeadImport::NO_SOURCE, $data['method'], LeadImport::ASKED, $request->user()); // confirmed above

        return back()->with($import->counts['added'] > 0 ? 'success' : 'warning', $this->describe($import->counts));
    }

    /** Puts people in the queue. The scheduled command sends the messages slowly. */
    public function invite(Request $request, Invitations $invitations, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['leads' => ['required', 'array', 'max:'.max(self::PER_PAGE)], 'leads.*' => ['string', 'size:26']]);
        if ($invitations->missing() !== []) {
            return back()->with('error', 'Invitations cannot be sent yet. The list above the leads shows what is missing.');
        }
        $count = $invitations->queue(array_values($data['leads']));
        $audit->record('leads.invited', null, ['count' => $count], $request->user()->id, 'admin');
        $skipped = count($data['leads']) - $count;

        return back()->with($count > 0 ? 'success' : 'warning', "{$count} waiting to be sent.".($skipped > 0 ? " {$skipped} left out: they have an account, were invited recently or cannot be invited." : ''));
    }

    public function cancelInvitations(Request $request, Invitations $invitations, Audit $audit): RedirectResponse
    {
        $count = $invitations->cancel();
        $audit->record('leads.invitations_cancelled', null, ['count' => $count], $request->user()->id, 'admin');

        return back()->with('success', "{$count} waiting invitations cancelled.");
    }

    /** Takes a batch back. People who joined or were invited since stay: we must remember that we wrote to them. */
    public function undo(LeadImport $import, Request $request, Audit $audit): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($import, $request, $audit) {
            $deleted = $import->leads()->where('status', 'new')->where('invites_sent', 0)->delete();
            $audit->record('leads.import_undone', $import, ['label' => $import->label, 'deleted' => $deleted], $request->user()->id, 'admin');
            if (! $import->leads()->exists()) {
                $import->delete();
            }

            return $deleted;
        });

        return back()->with('success', "Import undone. {$deleted} leads deleted.");
    }

    /** They asked us not to write, or should not be in the list: deleted, and never added again. */
    public function remove(Request $request, Suppressions $suppressions, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['leads' => ['required', 'array', 'max:'.max(self::PER_PAGE)], 'leads.*' => ['string', 'size:26']]);
        $count = DB::transaction(function () use ($data, $suppressions, $audit, $request) {
            $emails = Lead::query()->whereIn('ulid', $data['leads'])->lockForUpdate()->pluck('email')->all();
            $suppressions->add($emails);
            Lead::query()->whereIn('email', $emails)->delete();
            $audit->record('leads.removed', null, ['count' => count($emails)], $request->user()->id, 'admin');

            return count($emails);
        });

        return back()->with('success', $count === 1 ? '1 person removed. They cannot be added again.' : "{$count} people removed. They cannot be added again.");
    }

    /** @param array<string, int> $counts */
    private function describe(array $counts): string
    {
        $parts = [];
        foreach (self::RESULTS as $key => $words) {
            if ($key === 'added' || ($counts[$key] ?? 0) > 0) {
                $parts[] = number_format($counts[$key] ?? 0).' '.$words;
            }
        }

        return implode(', ', $parts).'.';
    }
}
