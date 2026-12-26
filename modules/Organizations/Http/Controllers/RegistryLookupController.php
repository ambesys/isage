<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Registries\CompanyRegistry;
use Modules\Integrations\Registries\JournalRegistry;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Actions\ManageIdentifiers;
use Modules\Organizations\Models\Organization;

/**
 * Looks up a journal or company when a member asks for it, to fill in the
 * registration form. A lookup stores nothing in the database.
 */
class RegistryLookupController
{
    public function __construct(private readonly ManageIdentifiers $identifiers) {}

    public function journal(Request $request, JournalRegistry $journals): JsonResponse
    {
        $issn = IdentifierTypes::organization()->normalise('issn_print', $this->input($request));
        if ($issn === null) {
            return response()->json(['status' => 'invalid', 'results' => []]);
        }

        return $this->answer('issn_print', fn () => array_filter([$journals->find($issn)]), fn () => $issn);
    }

    public function company(Request $request, CompanyRegistry $companies): JsonResponse
    {
        $input = $this->input($request);
        $lei = IdentifierTypes::organization()->normalise('lei', $input);
        if ($lei === null && mb_strlen($input) < 3) {
            return response()->json(['status' => 'invalid', 'results' => []]);
        }

        return $this->answer('lei', fn () => $lei !== null ? array_filter([$companies->find($lei)]) : $companies->search($input), fn (array $company) => $company['lei']);
    }

    private function input(Request $request): string
    {
        $q = $request->query('q');

        return is_string($q) ? trim(mb_substr($q, 0, 150)) : '';
    }

    /**
     * @param  callable(): array<int, array<string, mixed>>  $find
     * @param  callable(array<string, mixed>): string  $number
     */
    private function answer(string $type, callable $find, callable $number): JsonResponse
    {
        try {
            $results = array_values($find());
        } catch (RegistryUnavailable) {
            return response()->json(['status' => 'unavailable', 'results' => []]);
        }

        return response()->json([
            'status' => $results === [] ? 'not_found' : 'found',
            'results' => array_map(fn (array $result) => $result + ['page' => $this->page($type, $number($result))], $results),
        ]);
    }

    /** @return array{name: string, url: string}|null the public page that already holds this number */
    private function page(string $type, string $value): ?array
    {
        $holder = $this->identifiers->holder((string) IdentifierTypes::organization()->exclusiveKey($type, $value));
        $page = $holder ? Organization::query()->public()->find($holder->organization_id) : null;

        return $page ? ['name' => $page->official_name, 'url' => route('organizations.show', $page->slug)] : null;
    }
}
