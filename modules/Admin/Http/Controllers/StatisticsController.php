<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Admin\Services\Statistics;
use Modules\Platform\Services\Audit;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatisticsController
{
    public function index(Statistics $statistics): Response
    {
        $now = $statistics->now();
        $earlier = $statistics->earlier();

        return Inertia::render('Admin/Statistics', [
            'groups' => collect(Statistics::METRICS)->map(fn (array $about, string $metric) => [
                'metric' => $metric,
                'group' => $about[0],
                'label' => $about[1],
                'value' => $now[$metric],
                'change' => isset($earlier['values'][$metric]) ? $now[$metric] - $earlier['values'][$metric] : null,
            ])->groupBy('group'),
            'since' => $earlier['date'] ?? null,
            'registrations' => $statistics->registrations(),
            'returning' => $statistics->returning(),
            'canExport' => (bool) request()->user()?->can('reports.export_csv'),
        ]);
    }

    /** One line per day. Totals only, never about one person. */
    public function export(Audit $audit): StreamedResponse
    {
        $audit->record('statistics.exported');

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', ...array_keys(Statistics::METRICS)], escape: '');
            $line = fn (string $date, array $values) => fputcsv($out, [$date, ...array_map(fn (string $m) => $values[$m] ?? '', array_keys(Statistics::METRICS))], escape: '');
            $date = null;
            $values = [];
            foreach (DB::table('statistics_daily')->orderBy('date')->orderBy('metric')->cursor() as $row) {
                $day = substr((string) $row->date, 0, 10);
                if ($date !== null && $day !== $date) {
                    $line($date, $values);
                    $values = [];
                }
                $date = $day;
                $values[$row->metric] = $row->value;
            }
            if ($date !== null) {
                $line($date, $values);
            }
            fclose($out);
        }, 'statistics-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }
}
