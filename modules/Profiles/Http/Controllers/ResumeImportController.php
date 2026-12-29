<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\BasicsForm;
use Modules\Profiles\Services\ProfileInterests;
use Modules\Profiles\Services\ResumeImport;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;

/** /app/profile/import: upload a résumé or read the ORCID record, check what we found, and only then add it to the profile. */
class ResumeImportController
{
    public function __construct(private readonly ResumeImport $import) {}

    public function create(Request $request): Response
    {
        return $this->page($request, null);
    }

    /** Answers with the page itself instead of a redirect, so that nothing has to be kept in between. */
    public function read(Request $request): Response
    {
        $request->validate(
            ['file' => ['required', 'file', 'max:'.ResumeImport::MAX_KB, 'mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document']],
            ['file.*' => 'Choose a PDF or Word file (.docx) of at most 5 MB.'],
        );

        return $this->page($request, $this->import->read($request->file('file'), $this->profile($request)));
    }

    public function readOrcid(Request $request): Response
    {
        return $this->page($request, $this->import->readOrcid($this->profile($request)));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'basics' => ['array:headline,bio,country_code,city'],
            ...collect(BasicsForm::rules())->only(['headline', 'bio', 'country_code', 'city'])->mapWithKeys(fn (array $rule, string $key) => ['basics.'.$key => $rule]),
            ...ProfileInterests::rules('array'),
            'items' => ['array', 'max:100'],
            'items.*.section' => ['required', Rule::in(ResumeImport::SECTIONS)],
            'items.*.data' => ['array'],
        ]);
        $added = $this->import->save($this->profile($request), $data['basics'] ?? [], $data['interests'] ?? [], $data['items'] ?? []);

        return redirect('/app/profile/setup')->with('success', $added > 0 ? "Your profile is filled in: {$added} ".($added === 1 ? 'entry' : 'entries').' added.' : 'Your profile is filled in.');
    }

    /** @param array<string, mixed>|null $found */
    private function page(Request $request, ?array $found): Response
    {
        return Inertia::render('App/Profile/Import', [
            'found' => $found === null ? null : $found + ['now' => $this->profile($request)->only(['headline', 'bio', 'country_code', 'city'])],
            'orcid' => $this->import->orcidOf($request->user()->id),
            'sections' => collect(ProfileSections::items())->only(ResumeImport::SECTIONS)
                ->map(fn (array $s, string $key) => ['title' => ProfileSections::SECTIONS[$key], 'fields' => $s['fields']]),
            'countries' => Countries::getNames(),
        ]);
    }

    private function profile(Request $request): IndividualProfile
    {
        return IndividualProfile::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
