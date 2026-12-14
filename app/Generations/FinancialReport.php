<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\ProviderEnvironment;
use App\Pixelforge\UsageReportRepository;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * @phpstan-import-type UsageDay from UsageReportRepository
 * @phpstan-import-type UsageTotals from UsageReportRepository
 * @phpstan-import-type UsageReport from UsageReportRepository
 *
 * @phpstan-type TokenTotals array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}
 * @phpstan-type LocalTotals array{generation_count: int, credit_spend: string, provider_cost: string, profit: string}
 * @phpstan-type LocalRange array{generation_count: int, credit_spend: string, provider_cost: string, profit: string, tokens: TokenTotals, tokens_complete: bool}
 * @phpstan-type DailyReconciliation array{status: 'match'|'mismatch'|'unavailable', generation_count_difference: int|null, provider_cost_difference: string|null, token_differences: TokenTotals|null, tokens_status: 'available'|'incomplete'|'unavailable'}
 * @phpstan-type DailyFinancialRow array{date: string, generation_count: int, credit_spend: string, provider_cost: string, profit: string, tokens: TokenTotals, tokens_complete: bool, discrepancy_count: int, provider: UsageDay|null, reconciliation: DailyReconciliation}
 * @phpstan-type FinancialRow array{date: string, user: array{id: int, name: string, email: string}, generation_count: int, credit_spend: string, provider_cost: string, profit: string}
 * @phpstan-type FinancialDiscrepancy array{generation_uuid: string, user: array{id: int, name: string}, date: string|null, type: string, message: string}
 * @phpstan-type Attribution array{fingerprint: string, included_generation_count: int, excluded_generation_count: int, different_fingerprint_count: int, legacy_generation_count: int}
 * @phpstan-type RangeDifference array{generation_count: int, provider_cost: string, tokens: TokenTotals, tokens_status: 'available'|'incomplete'}
 * @phpstan-type RangeReconciliation array{status: 'match'|'mismatch'|'unavailable', local: LocalRange, provider_total: UsageTotals|null, provider_daily_total: UsageTotals|null, provider_total_difference: RangeDifference|null, provider_daily_difference: RangeDifference|null}
 * @phpstan-type FinancialReportResult array{attribution: Attribution, rows: list<FinancialRow>, totals: LocalTotals, daily: list<DailyFinancialRow>, reconciliation?: RangeReconciliation, discrepancies: list<FinancialDiscrepancy>}
 */
class FinancialReport
{
    private const array TOKEN_KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    private const string ZERO = '0.000000000';

    /**
     * @param  UsageReport|null  $usage
     * @return FinancialReportResult
     */
    public function build(string $startDate, string $endDate, ?int $userId, ?array $usage): array
    {
        $rangeStart = CarbonImmutable::parse($startDate, 'UTC')->startOfDay();
        $rangeEnd = CarbonImmutable::parse($endDate, 'UTC')->startOfDay();
        $generations = Generation::query()
            ->select([
                'id', 'uuid', 'user_id', 'status', 'usage', 'actual_user_charge',
                'actual_provider_cost', 'provider_completed_at', 'completed_at', 'provider_fingerprint',
            ])
            ->with(['user:id,name,email'])
            ->where('status', GenerationStatus::Succeeded)
            ->where(function ($query) use ($rangeStart, $rangeEnd): void {
                $query
                    ->whereRaw('COALESCE(provider_completed_at, completed_at) >= ? AND COALESCE(provider_completed_at, completed_at) < ?', [
                        $rangeStart,
                        $rangeEnd->addDay(),
                    ])
                    ->orWhere(function ($query): void {
                        $query->whereNull('provider_completed_at')->whereNull('completed_at');
                    });
            })
            ->orderBy('id')
            ->get();

        /** @var array<string, DailyFinancialRow> $daily */
        $daily = [];
        for ($date = $rangeStart; $date->lessThanOrEqualTo($rangeEnd); $date = $date->addDay()) {
            $daily[$date->toDateString()] = $this->emptyLocalDay($date->toDateString());
        }

        /** @var array<string, FinancialRow> $rows */
        $rows = [];
        /** @var list<FinancialDiscrepancy> $discrepancies */
        $discrepancies = [];
        $currentFingerprint = ProviderEnvironment::fingerprint();
        /** @var Attribution $attribution */
        $attribution = [
            'fingerprint' => $currentFingerprint,
            'included_generation_count' => 0,
            'excluded_generation_count' => 0,
            'different_fingerprint_count' => 0,
            'legacy_generation_count' => 0,
        ];

        foreach ($generations as $generation) {
            $completedAt = $generation->provider_completed_at ?? $generation->completed_at;
            $date = $completedAt?->utc()->toDateString();
            $matchesUser = $userId === null || $generation->user_id === $userId;
            $hasCurrentFingerprint = $generation->provider_fingerprint === $currentFingerprint;

            if ($hasCurrentFingerprint) {
                $attribution['included_generation_count']++;
            } else {
                $attribution['excluded_generation_count']++;
                $legacyAttribution = $generation->provider_fingerprint === null;
                $attribution[$legacyAttribution ? 'legacy_generation_count' : 'different_fingerprint_count']++;

                if ($matchesUser) {
                    $discrepancies[] = $this->discrepancy(
                        $generation,
                        $legacyAttribution ? 'missing_provider_fingerprint' : 'provider_fingerprint_mismatch',
                        $date,
                        $legacyAttribution
                            ? 'This legacy Generation has no provider environment fingerprint. It is excluded from current-key reconciliation but retained in local per-user and selected-range totals.'
                            : 'This Generation belongs to a different Pixelforge API key or base URL. It is excluded from current-key reconciliation but retained in local per-user and selected-range totals.',
                    );
                }
            }

            if ($completedAt === null) {
                if ($matchesUser) {
                    $discrepancies[] = $this->discrepancy(
                        $generation,
                        'missing_completion_timestamp',
                        null,
                        'This successful Generation has no provider or legacy local completion timestamp and cannot be assigned to a billing day.',
                    );
                }

                continue;
            }

            if (! isset($daily[$date])) {
                continue;
            }

            if ($generation->provider_completed_at === null) {
                $daily[$date]['discrepancy_count']++;

                if ($matchesUser) {
                    $discrepancies[] = $this->discrepancy(
                        $generation,
                        'legacy_completion_fallback',
                        $date,
                        'The legacy local completion timestamp was used because the provider completion timestamp is missing.',
                    );
                }
            } elseif ($generation->completed_at !== null
                && $generation->provider_completed_at->utc()->toDateString() !== $generation->completed_at->utc()->toDateString()) {
                $daily[$date]['discrepancy_count']++;

                if ($matchesUser) {
                    $discrepancies[] = $this->discrepancy(
                        $generation,
                        'conflicting_completion_timestamps',
                        $date,
                        'Provider and local completion timestamps disagree; the authoritative provider completion day was used.',
                    );
                }
            }

            if ($generation->actual_user_charge === null || $generation->actual_provider_cost === null) {
                $daily[$date]['discrepancy_count']++;

                if ($matchesUser) {
                    $discrepancies[] = $this->discrepancy(
                        $generation,
                        'missing_actual_charges',
                        $date,
                        'Actual charges are missing, so this successful Generation is excluded from financial totals.',
                    );
                }

                continue;
            }

            if (! $hasCurrentFingerprint) {
                $daily[$date]['discrepancy_count']++;
            } else {
                $day = &$daily[$date];
                $day['generation_count']++;
                $day['credit_spend'] = $this->add($day['credit_spend'], $generation->actual_user_charge);
                $day['provider_cost'] = $this->add($day['provider_cost'], $generation->actual_provider_cost);

                if ($generation->usage === null) {
                    $day['tokens_complete'] = false;
                    $day['discrepancy_count']++;

                    if ($matchesUser) {
                        $discrepancies[] = $this->discrepancy(
                            $generation,
                            'missing_usage',
                            $date,
                            'Token usage is unavailable; financial totals still include this Generation, but local token reconciliation is incomplete.',
                        );
                    }
                } else {
                    foreach (self::TOKEN_KEYS as $key) {
                        $day['tokens'][$key] += (int) $generation->usage[$key];
                    }
                }

                unset($day);
            }

            if ($matchesUser) {
                $key = $date.':'.$generation->user_id;

                if (! isset($rows[$key])) {
                    $rows[$key] = [
                        'date' => $date,
                        'user' => [
                            'id' => $generation->user->id,
                            'name' => $generation->user->name,
                            'email' => $generation->user->email,
                        ],
                        'generation_count' => 0,
                        'credit_spend' => self::ZERO,
                        'provider_cost' => self::ZERO,
                        'profit' => self::ZERO,
                    ];
                }

                $rows[$key]['generation_count']++;
                $rows[$key]['credit_spend'] = $this->add($rows[$key]['credit_spend'], $generation->actual_user_charge);
                $rows[$key]['provider_cost'] = $this->add($rows[$key]['provider_cost'], $generation->actual_provider_cost);
            }

        }

        foreach ($daily as &$day) {
            $day['profit'] = $this->subtract($day['credit_spend'], $day['provider_cost']);
        }
        unset($day);

        $rows = array_values($rows);
        usort($rows, fn (array $left, array $right): int => [$left['date'], $left['user']['name'], $left['user']['id']]
            <=> [$right['date'], $right['user']['name'], $right['user']['id']]);

        foreach ($rows as &$row) {
            $row['profit'] = $this->subtract($row['credit_spend'], $row['provider_cost']);
        }
        unset($row);

        $localRange = $this->summarizeLocalDays($daily);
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
                'status' => 'unavailable',
                'local' => $localRange,
                'provider_total' => null,
                'provider_daily_total' => null,
                'provider_total_difference' => null,
                'provider_daily_difference' => null,
            ]
            : [
                'status' => $this->reconciliationStatus($localRange, $usage['total'])
                    && $this->reconciliationStatus($localRange, $providerDailyTotal)
                    ? 'match'
                    : 'mismatch',
                'local' => $localRange,
                'provider_total' => $usage['total'],
                'provider_daily_total' => $providerDailyTotal,
                'provider_total_difference' => $this->rangeDifference($localRange, $usage['total']),
                'provider_daily_difference' => $this->rangeDifference($localRange, $providerDailyTotal),
            ];

        return [
            'attribution' => $attribution,
            'rows' => $rows,
            'totals' => $this->summarizeRows($rows),
            'daily' => array_values($daily),
            ...($reconciliation['status'] === 'match' ? [] : ['reconciliation' => $reconciliation]),
            'discrepancies' => $discrepancies,
        ];
    }

    /** @return DailyFinancialRow */
    private function emptyLocalDay(string $date): array
    {
        return [
            'date' => $date,
            'generation_count' => 0,
            'credit_spend' => self::ZERO,
            'provider_cost' => self::ZERO,
            'profit' => self::ZERO,
            'tokens' => array_fill_keys(self::TOKEN_KEYS, 0),
            'tokens_complete' => true,
            'discrepancy_count' => 0,
            'provider' => null,
            'reconciliation' => $this->unavailableDailyReconciliation(),
        ];
    }

    /** @return FinancialDiscrepancy */
    private function discrepancy(Generation $generation, string $type, ?string $date, string $message): array
    {
        return [
            'generation_uuid' => $generation->uuid,
            'user' => [
                'id' => $generation->user->id,
                'name' => $generation->user->name,
            ],
            'date' => $date,
            'type' => $type,
            'message' => __($message),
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
            && $this->amountsEqual($day['provider_cost'], $providerDay['cost_usd']);

        foreach (self::TOKEN_KEYS as $key) {
            $tokenDifferences[$key] = $day['tokens'][$key] - $providerDay[$key];

            if ($day['tokens_complete'] && $tokenDifferences[$key] !== 0) {
                $matches = false;
            }
        }

        return [
            'status' => $matches ? 'match' : 'mismatch',
            'generation_count_difference' => $day['generation_count'] - $providerDay['generations'],
            'provider_cost_difference' => $this->subtract($day['provider_cost'], $providerDay['cost_usd']),
            'token_differences' => $tokenDifferences,
            'tokens_status' => $day['tokens_complete'] ? 'available' : 'incomplete',
        ];
    }

    /** @return DailyReconciliation */
    private function unavailableDailyReconciliation(): array
    {
        return [
            'status' => 'unavailable',
            'generation_count_difference' => null,
            'provider_cost_difference' => null,
            'token_differences' => null,
            'tokens_status' => 'unavailable',
        ];
    }

    /**
     * @param  array<string, DailyFinancialRow>  $daily
     * @return LocalRange
     */
    private function summarizeLocalDays(array $daily): array
    {
        $total = [
            'generation_count' => 0,
            'credit_spend' => self::ZERO,
            'provider_cost' => self::ZERO,
            'profit' => self::ZERO,
            'tokens' => array_fill_keys(self::TOKEN_KEYS, 0),
            'tokens_complete' => true,
        ];

        foreach ($daily as $day) {
            $total['generation_count'] += $day['generation_count'];
            $total['credit_spend'] = $this->add($total['credit_spend'], $day['credit_spend']);
            $total['provider_cost'] = $this->add($total['provider_cost'], $day['provider_cost']);
            $total['tokens_complete'] = $total['tokens_complete'] && $day['tokens_complete'];

            foreach (self::TOKEN_KEYS as $key) {
                $total['tokens'][$key] += $day['tokens'][$key];
            }
        }

        $total['profit'] = $this->subtract($total['credit_spend'], $total['provider_cost']);

        return $total;
    }

    /**
     * @param  list<FinancialRow>  $rows
     * @return LocalTotals
     */
    private function summarizeRows(array $rows): array
    {
        $total = [
            'generation_count' => 0,
            'credit_spend' => self::ZERO,
            'provider_cost' => self::ZERO,
            'profit' => self::ZERO,
        ];

        foreach ($rows as $row) {
            $total['generation_count'] += $row['generation_count'];
            $total['credit_spend'] = $this->add($total['credit_spend'], $row['credit_spend']);
            $total['provider_cost'] = $this->add($total['provider_cost'], $row['provider_cost']);
        }

        $total['profit'] = $this->subtract($total['credit_spend'], $total['provider_cost']);

        return $total;
    }

    /**
     * @param  list<UsageDay>  $days
     * @return UsageTotals
     */
    private function summarizeProviderDays(array $days): array
    {
        $total = [
            'generations' => 0,
            'cost_usd' => self::ZERO,
        ];

        foreach (self::TOKEN_KEYS as $key) {
            $total[$key] = 0;
        }

        foreach ($days as $day) {
            $total['generations'] += $day['generations'];
            $total['cost_usd'] = $this->add($total['cost_usd'], $day['cost_usd']);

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
            && $this->amountsEqual($local['provider_cost'], $provider['cost_usd']);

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
            'provider_cost' => $this->subtract($local['provider_cost'], $provider['cost_usd']),
            'tokens' => [],
            'tokens_status' => $local['tokens_complete'] ? 'available' : 'incomplete',
        ];

        foreach (self::TOKEN_KEYS as $key) {
            $difference['tokens'][$key] = $local['tokens'][$key] - $provider[$key];
        }

        return $difference;
    }

    private function add(string $left, string $right): string
    {
        return (string) BigDecimal::of($left)->plus(BigDecimal::of($right));
    }

    private function subtract(string $left, string $right): string
    {
        return (string) BigDecimal::of($left)->minus(BigDecimal::of($right));
    }

    private function amountsEqual(string $left, string $right): bool
    {
        return BigDecimal::of($left)->isEqualTo(BigDecimal::of($right));
    }
}
