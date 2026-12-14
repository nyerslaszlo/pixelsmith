<?php

namespace App\Services\Generations;

use App\Enums\FinancialReconciliationStatus;
use App\Services\Pixelforge\UsageReportRepository;

/**
 * @phpstan-import-type DailyFinancialRow from FinancialReportLocalBuilder
 * @phpstan-import-type DailyReconciliation from FinancialReportLocalBuilder
 * @phpstan-import-type LocalRange from FinancialReportLocalBuilder
 * @phpstan-import-type LocalReport from FinancialReportLocalBuilder
 * @phpstan-import-type TokenTotals from FinancialReportLocalBuilder
 * @phpstan-import-type UsageDay from UsageReportRepository
 * @phpstan-import-type UsageReport from UsageReportRepository
 * @phpstan-import-type UsageTotals from UsageReportRepository
 *
 * @phpstan-type RangeDifference array{generation_count: int, provider_cost: string, tokens: TokenTotals, tokens_status: string}
 * @phpstan-type RangeReconciliation array{status: string, local: LocalRange, provider_total: UsageTotals|null, provider_daily_total: UsageTotals|null, provider_total_difference: RangeDifference|null, provider_daily_difference: RangeDifference|null}
 * @phpstan-type ReconcileResult array{daily: list<DailyFinancialRow>, reconciliation: RangeReconciliation|null}
 */
final class FinancialReportReconciliation
{
    private const array TOKEN_KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    /**
     * @param  LocalReport  $local
     * @param  UsageReport|null  $usage
     * @return ReconcileResult
     */
    public function reconcile(array $local, ?array $usage): array
    {
        $daily = $local['daily'];
        $localRange = $local['local_range'];
        /** @var array<string, UsageDay> $providerDays */
        $providerDays = [];
        $providerDailyTotal = null;

        if ($usage !== null) {
            foreach ($usage['data'] as $providerDay) {
                $providerDays[$providerDay['date']] = $providerDay;
            }

            $providerDailyTotal = $this->summarizeProviderDays($usage['data']);
        }

        foreach ($daily as $date => &$day) {
            $providerDay = $providerDays[$date] ?? null;
            $day['provider'] = $providerDay;
            $day['reconciliation'] = $providerDay === null
                ? $this->unavailableDailyReconciliation()
                : $this->reconcileDay($day, $providerDay);
        }
        unset($day);

        $reconciliation = $usage === null
            ? [
                'status' => FinancialReconciliationStatus::Unavailable->value,
                'local' => $localRange,
                'provider_total' => null,
                'provider_daily_total' => null,
                'provider_total_difference' => null,
                'provider_daily_difference' => null,
            ]
            : [
                'status' => $this->reconciliationStatus($localRange, $usage['total'])
                    && $this->reconciliationStatus($localRange, $providerDailyTotal)
                    ? FinancialReconciliationStatus::Match->value
                    : FinancialReconciliationStatus::Mismatch->value,
                'local' => $localRange,
                'provider_total' => $usage['total'],
                'provider_daily_total' => $providerDailyTotal,
                'provider_total_difference' => $this->rangeDifference($localRange, $usage['total']),
                'provider_daily_difference' => $this->rangeDifference($localRange, $providerDailyTotal),
            ];

        return [
            'daily' => array_values($daily),
            'reconciliation' => $reconciliation['status'] === FinancialReconciliationStatus::Match->value
                ? null
                : $reconciliation,
        ];
    }

    /**
     * @param  DailyFinancialRow  $day
     * @param  UsageDay  $providerDay
     * @return DailyReconciliation
     */
    private function reconcileDay(array $day, array $providerDay): array
    {
        $tokenDifferences = [];
        $matches = $day['generation_count'] === $providerDay['generations']
            && FinancialAmount::equal($day['provider_cost'], $providerDay['cost_usd']);

        foreach (self::TOKEN_KEYS as $key) {
            $tokenDifferences[$key] = $day['tokens'][$key] - $providerDay[$key];

            if ($day['tokens_complete'] && $tokenDifferences[$key] !== 0) {
                $matches = false;
            }
        }

        return [
            'status' => $matches
                ? FinancialReconciliationStatus::Match->value
                : FinancialReconciliationStatus::Mismatch->value,
            'generation_count_difference' => $day['generation_count'] - $providerDay['generations'],
            'provider_cost_difference' => FinancialAmount::subtract($day['provider_cost'], $providerDay['cost_usd']),
            'token_differences' => $tokenDifferences,
            'tokens_status' => $day['tokens_complete'] ? 'available' : 'incomplete',
        ];
    }

    /** @return DailyReconciliation */
    private function unavailableDailyReconciliation(): array
    {
        return [
            'status' => FinancialReconciliationStatus::Unavailable->value,
            'generation_count_difference' => null,
            'provider_cost_difference' => null,
            'token_differences' => null,
            'tokens_status' => 'unavailable',
        ];
    }

    /**
     * @param  list<UsageDay>  $days
     * @return UsageTotals
     */
    private function summarizeProviderDays(array $days): array
    {
        $total = [
            'generations' => 0,
            'cost_usd' => FinancialAmount::ZERO,
        ];

        foreach (self::TOKEN_KEYS as $key) {
            $total[$key] = 0;
        }

        foreach ($days as $day) {
            $total['generations'] += $day['generations'];
            $total['cost_usd'] = FinancialAmount::add($total['cost_usd'], $day['cost_usd']);

            foreach (self::TOKEN_KEYS as $key) {
                $total[$key] += $day[$key];
            }
        }

        return $total;
    }

    /**
     * @param  LocalRange  $local
     * @param  UsageTotals  $provider
     */
    private function reconciliationStatus(array $local, array $provider): bool
    {
        $matches = $local['generation_count'] === $provider['generations']
            && FinancialAmount::equal($local['provider_cost'], $provider['cost_usd']);

        if (! $local['tokens_complete']) {
            return $matches;
        }

        foreach (self::TOKEN_KEYS as $key) {
            if ($local['tokens'][$key] !== $provider[$key]) {
                return false;
            }
        }

        return $matches;
    }

    /**
     * @param  LocalRange  $local
     * @param  UsageTotals  $provider
     * @return RangeDifference
     */
    private function rangeDifference(array $local, array $provider): array
    {
        $difference = [
            'generation_count' => $local['generation_count'] - $provider['generations'],
            'provider_cost' => FinancialAmount::subtract($local['provider_cost'], $provider['cost_usd']),
            'tokens' => [],
            'tokens_status' => $local['tokens_complete'] ? 'available' : 'incomplete',
        ];

        foreach (self::TOKEN_KEYS as $key) {
            $difference['tokens'][$key] = $local['tokens'][$key] - $provider[$key];
        }

        return $difference;
    }
}
