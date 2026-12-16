<?php

namespace App\Support\Singleton;

use Illuminate\Support\Facades\DB;

class CookieConsentMetricSingletonResolver
{
    /**
     * @return array{row_count: int, has_duplicates: bool}
     */
    public function audit(): array
    {
        $rowCount = (int) DB::table('cookie_consent_metrics')->count();

        return [
            'row_count' => $rowCount,
            'has_duplicates' => $rowCount > 1,
        ];
    }

    /**
     * @return array{
     *     row_count: int,
     *     rows_deleted: int,
     *     dry_run: bool,
     * }
     */
    public function resolve(bool $dryRun = false): array
    {
        $report = [
            'row_count' => 0,
            'rows_deleted' => 0,
            'dry_run' => $dryRun,
        ];

        $rows = DB::table('cookie_consent_metrics')->orderBy('id')->get();
        $report['row_count'] = $rows->count();

        if ($rows->count() < 2) {
            return $report;
        }

        $canonical = $rows->first();
        $duplicates = $rows->slice(1);

        $totals = [
            'accept_all_count' => 0,
            'reject_all_count' => 0,
            'custom_count' => 0,
            'withdrawal_count' => 0,
        ];

        foreach ($rows as $row) {
            foreach ($totals as $column => $value) {
                $totals[$column] += (int) $row->{$column};
            }
        }

        $run = function () use ($canonical, $duplicates, $totals, &$report, $dryRun): void {
            if (! $dryRun) {
                DB::table('cookie_consent_metrics')
                    ->where('id', $canonical->id)
                    ->update($totals + ['updated_at' => now()]);

                DB::table('cookie_consent_metrics')
                    ->whereIn('id', $duplicates->pluck('id')->all())
                    ->delete();
            }

            $report['rows_deleted'] = $duplicates->count();
        };

        if ($dryRun) {
            $run();

            return $report;
        }

        DB::transaction($run);

        return $report;
    }
}
