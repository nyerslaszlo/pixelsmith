<?php

namespace App\Services\Generations;

use App\Services\Pixelforge\UsageReportRepository;
use Carbon\CarbonImmutable;

/**
 * @phpstan-import-type Attribution from FinancialReportLocalBuilder
 * @phpstan-import-type DailyFinancialRow from FinancialReportLocalBuilder
 * @phpstan-import-type FinancialDiscrepancy from FinancialReportLocalBuilder
 * @phpstan-import-type FinancialRow from FinancialReportLocalBuilder
 * @phpstan-import-type LocalTotals from FinancialReportLocalBuilder
 * @phpstan-import-type RangeReconciliation from FinancialReportReconciliation
 * @phpstan-import-type UsageReport from UsageReportRepository
 *
 * @phpstan-type FinancialReportResult array{attribution: Attribution, rows: list<FinancialRow>, totals: LocalTotals, daily: list<DailyFinancialRow>, reconciliation?: RangeReconciliation, discrepancies: list<FinancialDiscrepancy>}
 */
class FinancialReport
{
    public function __construct(
        private FinancialReportQuery $query,
        private FinancialReportLocalBuilder $local,
        private FinancialReportReconciliation $reconciliation,
    ) {}

    /**
     * @param  UsageReport|null  $usage
     * @return FinancialReportResult
     */
    public function build(string $startDate, string $endDate, ?int $userId, ?array $usage): array
    {
        $rangeStart = CarbonImmutable::parse($startDate, 'UTC')->startOfDay();
        $rangeEnd = CarbonImmutable::parse($endDate, 'UTC')->startOfDay();
        $local = $this->local->build(
            $this->query->forRange($rangeStart, $rangeEnd),
            $rangeStart,
            $rangeEnd,
            $userId,
        );
        $reconciliation = $this->reconciliation->reconcile($local, $usage);

        return [
            'attribution' => $local['attribution'],
            'rows' => $local['rows'],
            'totals' => $local['totals'],
            'daily' => $reconciliation['daily'],
            ...($reconciliation['reconciliation'] === null ? [] : ['reconciliation' => $reconciliation['reconciliation']]),
            'discrepancies' => $local['discrepancies'],
        ];
    }
}
