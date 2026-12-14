<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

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
     * @param  array<string, mixed>|null  $usage
     * @return array<string, mixed>
     */
    public function build(string $startDate, string $endDate, ?int $userId, ?array $usage): array
    {
        $rangeStart = CarbonImmutable::parse($startDate, 'UTC')->startOfDay();
        $rangeEnd = CarbonImmutable::parse($endDate, 'UTC')->startOfDay();
        $generations = Generation::query()
            ->select([
                'id', 'uuid', 'user_id', 'status', 'usage', 'actual_user_charge',
                'actual_provider_cost', 'provider_completed_at', 'completed_at',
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

        $daily = [];
        for ($date = $rangeStart; $date->lessThanOrEqualTo($rangeEnd); $date = $date->addDay()) {
            $daily[$date->toDateString()] = $this->emptyLocalDay($date->toDateString());
        }

        $rows = [];
        $discrepancies = [];

        foreach ($generations as $generation) {
            $completedAt = $generation->provider_completed_at ?? $generation->completed_at;
            $matchesUser = $userId === null || $generation->user_id === $userId;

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

            $date = $completedAt->utc()->toDateString();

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
            } elseif ($generation->completed_at !== null && ! $generation->provider_completed_at->equalTo($generation->completed_at)) {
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

            unset($day);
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

        return [
            'rows' => $rows,
            'totals' => $this->summarizeRows($rows),
            'daily' => array_values($daily),
            'reconciliation' => $usage === null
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
                ],
            'discrepancies' => $discrepancies,
        ];
    }

    /** @return array<string, mixed> */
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
        ];
    }

    /** @return array<string, mixed> */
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
     * @param  array<string, mixed>  $day
     * @param  array<string, mixed>  $providerDay
     * @return array<string, mixed>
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

    /** @return array<string, mixed> */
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
     * @param  array<string, array<string, mixed>>  $daily
     * @return array<string, mixed>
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
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int|string>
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
     * @param  list<array<string, mixed>>  $days
     * @return array<string, mixed>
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
     * @param  array<string, mixed>  $local
     * @param  array<string, mixed>  $provider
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
     * @param  array<string, mixed>  $local
     * @param  array<string, mixed>  $provider
     * @return array<string, mixed>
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
