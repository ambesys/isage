<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Leads\Console\PurgeLeads;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Services\LeadImporter;
use Modules\Leads\Services\LeadReader;
use Modules\Leads\Services\Suppressions;
use Modules\Platform\Services\Audit;

/** People we may invite. Only Super Administrators have leads.manage (Gate::before); no role holds it. */
class LeadsController
{
    public const PER_PAGE = 50;

    /** What happened to an address, in the order shown. */
    private const RESULTS = [
        'added' => 'added', 'known' => 'already in the list', 'member' => 'already a member', 'repeated' => 'repeated', 'do_not_contact' => 'must not be contacted',
        'inactive' => 'unsubscribed, bounced or inactive', 'collected' => 'collected from web pages', 'invalid' => 'not a valid address', 'typo' => 'misspelt domain',
        'shared' => 'shared mailbox', 'number' => 'starts with a number', 'throwaway' => 'throwaway address',
    ];

    public function index(Request $request): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:190'], 'show' => ['nullable', Rule::in(['new', 'joined', 'no_mail'])], 'import' => ['nullable', 'string', 'size:26']]);
        $q = trim($filters['q'] ?? '');
        $like = addcslashes($q, '%_\\').'%';

        $leads = Lead::query()->with(['import', 'addedBy', 'referrer'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('name', 'like', '%'.$like)->orWhere('email_domain', 'like', $like)))
            ->when($filters['import'] ?? null, fn ($query, $ulid) => $query->whereHas('import', fn ($i) => $i->where('ulid', $ulid)))
            ->when($filters['show'] ?? null, fn ($query, $show) => $show === 'no_mail' ? $query->where('domain_check', 'no_mail') : $query->where('status', $show))
            ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn (Lead $l) => $l->only(['ulid', 'email', 'name', 'affiliation', 'country_code', 'status', 'domain_check']) + [
                'source' => $l->import?->label, 'added_by' => $l->addedBy?->name, 'referred_by' => $l->referrer?->name, 'added_at' => $l->created_at->toDateString(),
            ]);

        return Inertia::render('Admin/Leads/Index', [
            'leads' => $leads,
            'filters' => $filters,
            'totals' => ['all' => Lead::query()->count(), 'joined' => Lead::query()->where('status', 'joined')->count(), 'no_mail' => Lead::query()->where('domain_check', 'no_mail')->count()],
            'keepMonths' => PurgeLeads::KEEP_MONTHS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Leads/Import', [
            'bases' => LeadImport::BASES,
            'imports' => LeadImport::query()->with('addedBy')->withCount(['leads', 'leads as joined_count' => fn ($q) => $q->where('status', 'joined')])->latest('id')->limit(20)->get()
                ->map(fn (LeadImport $i) => [
                    'ulid' => $i->ulid, 'label' => $i->label, 'basis' => LeadImport::BASES[$i->basis] ?? $i->basis, 'added_by' => $i->addedBy?->name, 'at' => $i->created_at->toDateString(),
                    'result' => $this->describe($i->counts), 'left' => $i->getAttribute('leads_count'), 'joined' => $i->getAttribute('joined_count'),
                ]),
        ]);
    }

    public function store(Request $request, LeadReader $reader, LeadImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['file', 'text', 'single'])],
            'label' => ['required', 'string', 'min:3', 'max:120'],
            'basis' => ['required', Rule::in(array_keys(LeadImport::BASES))],
            'confirmed' => ['accepted'],
            'file' => ['exclude_unless:method,file', 'required', 'file', 'extensions:csv,txt', 'mimetypes:text/plain,text/csv,application/csv', 'max:8192'],
            'text' => ['exclude_unless:method,text', 'required', 'string', 'max:500000'],
            'email' => ['exclude_unless:method,single', 'required', 'string', 'email:rfc', 'max:254'],
            'name' => ['exclude_unless:method,single', 'nullable', 'string', 'max:160'],
            'affiliation' => ['exclude_unless:method,single', 'nullable', 'string', 'max:190'],
        ], ['confirmed.accepted' => 'Please confirm this first.']);

        $rows = match ($data['method']) {
            'file' => $reader->file($request->file('file')->getRealPath()),
            'text' => $reader->text($data['text']),
            default => [['email' => $data['email'], 'name' => $data['name'] ?? '', 'affiliation' => $data['affiliation'] ?? '']],
        };
        set_time_limit(120);
        $import = $importer->import($rows, $data['label'], $data['method'], $data['basis'], $request->user());

        return back()->with($import->counts['added'] > 0 ? 'success' : 'warning', $this->describe($import->counts));
    }

    /** Takes a batch back. People who joined since stay. */
    public function undo(LeadImport $import, Request $request, Audit $audit): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($import, $request, $audit) {
            $deleted = $import->leads()->where('status', 'new')->delete();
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
        $data = $request->validate(['leads' => ['required', 'array', 'max:'.self::PER_PAGE], 'leads.*' => ['string', 'size:26']]);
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
