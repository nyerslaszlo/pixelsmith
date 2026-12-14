<?php

namespace App\Services\Generations;

use App\Enums\FinancialReconciliationStatus;
use App\Models\Generation;
use App\Services\Pixelforge\ProviderEnvironment;
use App\Services\Pixelforge\UsageReportRepository;
use Carbon\CarbonImmutable;

/**
 * @phpstan-import-type UsageDay from UsageReportRepository
 *
 * @phpstan-type TokenTotals array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}
 * @phpstan-type LocalTotals array{generation_count: int, credit_spend: string, provider_cost: string, profit: string}
 * @phpstan-type LocalRange array{generation_count: int, credit_spend: string, provider_cost: string, profit: string, tokens: TokenTotals, tokens_complete: bool}
 * @phpstan-type DailyReconciliation array{status: string, generation_count_difference: int|null, provider_cost_difference: string|null, token_differences: TokenTotals|null, tokens_status: string}
 * @phpstan-type DailyFinancialRow array{date: string, generation_count: int, credit_spend: string, provider_cost: string, profit: string, tokens: TokenTotals, tokens_complete: bool, discrepancy_count: int, provider: UsageDay|null, reconciliation: DailyReconciliation}
 * @phpstan-type FinancialRow array{date: string, user: array{id: int, name: string, email: string}, generation_count: int, credit_spend: string, provider_cost: string, profit: string}
 * @phpstan-type FinancialDiscrepancy array{generation_uuid: string, user: array{id: int, name: string}, date: string|null, type: string, message: string}
 * @phpstan-type Attribution array{fingerprint: string, included_generation_count: int, excluded_generation_count: int, different_fingerprint_count: int, legacy_generation_count: int}
 * @phpstan-type LocalReport array{daily: array<string, DailyFinancialRow>, rows: list<FinancialRow>, totals: LocalTotals, attribution: Attribution, discrepancies: list<FinancialDiscrepancy>, local_range: LocalRange}
 */
final class FinancialReportLocalBuilder
{
    private const array TOKEN_KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    /**
     * @param  iterable<Generation>  $generations
     * @return LocalReport
     */
    public function build(iterable $generations, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, ?int $userId): array
    {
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
                $day['credit_spend'] = FinancialAmount::add($day['credit_spend'], $generation->actual_user_charge);
                $day['provider_cost'] = FinancialAmount::add($day['provider_cost'], $generation->actual_provider_cost);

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
                        'credit_spend' => FinancialAmount::ZERO,
                        'provider_cost' => FinancialAmount::ZERO,
                        'profit' => FinancialAmount::ZERO,
                    ];
                }

                $rows[$key]['generation_count']++;
                $rows[$key]['credit_spend'] = FinancialAmount::add($rows[$key]['credit_spend'], $generation->actual_user_charge);
                $rows[$key]['provider_cost'] = FinancialAmount::add($rows[$key]['provider_cost'], $generation->actual_provider_cost);
            }
        }

        foreach ($daily as &$day) {
            $day['profit'] = FinancialAmount::subtract($day['credit_spend'], $day['provider_cost']);
        }
        unset($day);

        $rows = array_values($rows);
        usort($rows, fn (array $left, array $right): int => [$left['date'], $left['user']['name'], $left['user']['id']]
            <=> [$right['date'], $right['user']['name'], $right['user']['id']]);

        foreach ($rows as &$row) {
            $row['profit'] = FinancialAmount::subtract($row['credit_spend'], $row['provider_cost']);
        }
        unset($row);

        return [
            'daily' => $daily,
            'rows' => $rows,
            'totals' => $this->summarizeRows($rows),
            'attribution' => $attribution,
            'discrepancies' => $discrepancies,
            'local_range' => $this->summarizeLocalDays($daily),
        ];
    }

    /** @return DailyFinancialRow */
    private function emptyLocalDay(string $date): array
    {
        return [
            'date' => $date,
            'generation_count' => 0,
            'credit_spend' => FinancialAmount::ZERO,
            'provider_cost' => FinancialAmount::ZERO,
            'profit' => FinancialAmount::ZERO,
            'tokens' => array_fill_keys(self::TOKEN_KEYS, 0),
            'tokens_complete' => true,
            'discrepancy_count' => 0,
            'provider' => null,
            'reconciliation' => $this->unavailableDailyReconciliation(),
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
     * @param  array<string, DailyFinancialRow>  $daily
     * @return LocalRange
     */
    private function summarizeLocalDays(array $daily): array
    {
        $total = [
            'generation_count' => 0,
            'credit_spend' => FinancialAmount::ZERO,
            'provider_cost' => FinancialAmount::ZERO,
            'profit' => FinancialAmount::ZERO,
            'tokens' => array_fill_keys(self::TOKEN_KEYS, 0),
            'tokens_complete' => true,
        ];

        foreach ($daily as $day) {
            $total['generation_count'] += $day['generation_count'];
            $total['credit_spend'] = FinancialAmount::add($total['credit_spend'], $day['credit_spend']);
            $total['provider_cost'] = FinancialAmount::add($total['provider_cost'], $day['provider_cost']);
            $total['tokens_complete'] = $total['tokens_complete'] && $day['tokens_complete'];

            foreach (self::TOKEN_KEYS as $key) {
                $total['tokens'][$key] += $day['tokens'][$key];
            }
        }

        $total['profit'] = FinancialAmount::subtract($total['credit_spend'], $total['provider_cost']);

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
            'credit_spend' => FinancialAmount::ZERO,
            'provider_cost' => FinancialAmount::ZERO,
            'profit' => FinancialAmount::ZERO,
        ];

        foreach ($rows as $row) {
            $total['generation_count'] += $row['generation_count'];
            $total['credit_spend'] = FinancialAmount::add($total['credit_spend'], $row['credit_spend']);
            $total['provider_cost'] = FinancialAmount::add($total['provider_cost'], $row['provider_cost']);
        }

        $total['profit'] = FinancialAmount::subtract($total['credit_spend'], $total['provider_cost']);

        return $total;
    }
}
