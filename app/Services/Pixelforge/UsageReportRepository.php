<?php

namespace App\Services\Pixelforge;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type UsageDayInput array{date: string, generations: mixed, input_text_tokens: mixed, input_image_tokens: mixed, output_tokens: mixed, reasoning_tokens: mixed, cost_usd: string}
 * @phpstan-type UsageTotalsInput array{generations: mixed, input_text_tokens: mixed, input_image_tokens: mixed, output_tokens: mixed, reasoning_tokens: mixed, cost_usd: string}
 * @phpstan-type UsageReportInput array{object: 'usage', start_date: string, end_date: string, data: array<int, UsageDayInput>, total: UsageTotalsInput}
 * @phpstan-type UsageDay array{date: string, generations: int, input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, cost_usd: string}
 * @phpstan-type UsageTotals array{generations: int, input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, cost_usd: string}
 * @phpstan-type UsageReport array{object: 'usage', start_date: string, end_date: string, data: list<UsageDay>, total: UsageTotals}
 */
class UsageReportRepository
{
    private const array COUNT_KEYS = [
        'generations',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    public function __construct(private readonly PixelforgeClient $client) {}

    /** @return UsageReport */
    public function forRange(string $startDate, string $endDate): array
    {
        try {
            /** @var UsageReport $payload */
            $payload = Cache::remember(
                'pixelforge:usage:'.ProviderEnvironment::fingerprint().':'.$startDate.':'.$endDate,
                (int) config('pixelforge.usage_cache_seconds'),
                fn (): array => $this->fetch($startDate, $endDate),
            );

            return $payload;
        } catch (ConnectionException|RequestException|ValidationException|PixelforgeOutboundRateLimited $exception) {
            throw new UsageReportUnavailable($exception);
        }
    }

    /** @return UsageReport */
    private function fetch(string $startDate, string $endDate): array
    {
        $payload = $this->client->usage($startDate, $endDate)->throw()->json();

        if (! is_array($payload)) {
            throw ValidationException::withMessages(['usage' => 'The Pixelforge usage response must be an object.']);
        }

        Validator::make($payload, $this->rules($startDate, $endDate))->validate();
        /** @var UsageReportInput $payload */
        $this->validateDailyRowsAndTotals($payload, $startDate, $endDate);

        /** @var UsageReport $payload */
        return $payload;
    }

    /** @return array<string, array<int, string>> */
    private function rules(string $startDate, string $endDate): array
    {
        $rules = [
            'object' => ['required', 'in:usage'],
            'start_date' => ['required', 'date_format:Y-m-d', 'in:'.$startDate],
            'end_date' => ['required', 'date_format:Y-m-d', 'in:'.$endDate],
            'data' => ['required', 'array', 'min:1'],
            'data.*.date' => ['required', 'date_format:Y-m-d'],
            'data.*.cost_usd' => ['required', 'string', 'regex:/^[0-9]+\.[0-9]{9}$/'],
            'total' => ['required', 'array'],
            'total.cost_usd' => ['required', 'string', 'regex:/^[0-9]+\.[0-9]{9}$/'],
        ];

        foreach (self::COUNT_KEYS as $key) {
            $rules["data.*.{$key}"] = ['required', 'integer', 'min:0'];
            $rules["total.{$key}"] = ['required', 'integer', 'min:0'];
        }

        return $rules;
    }

    /** @param UsageReportInput $payload */
    private function validateDailyRowsAndTotals(array $payload, string $startDate, string $endDate): void
    {
        $start = CarbonImmutable::parse($startDate, 'UTC');
        $end = CarbonImmutable::parse($endDate, 'UTC');
        $expectedDays = (int) $start->diffInDays($end) + 1;
        $days = $payload['data'];

        if (count($days) !== $expectedDays) {
            throw ValidationException::withMessages(['data' => 'The usage response must contain every day in the requested range.']);
        }

        $sums = array_fill_keys(self::COUNT_KEYS, 0);
        $cost = BigDecimal::of('0.000000000');

        foreach (array_values($days) as $index => $day) {
            $expectedDate = $start->addDays($index)->toDateString();

            if ($day['date'] !== $expectedDate) {
                throw ValidationException::withMessages(['data' => 'The usage response contains a missing, duplicate or out-of-order billing day.']);
            }

            foreach (self::COUNT_KEYS as $key) {
                if (! is_int($day[$key]) || ! is_int($payload['total'][$key])) {
                    throw ValidationException::withMessages(['usage' => 'Generation and token counts must be JSON integers.']);
                }

                $sums[$key] += $day[$key];
            }

            $cost = $cost->plus(BigDecimal::of($day['cost_usd']));
        }

        foreach (self::COUNT_KEYS as $key) {
            if ($payload['total'][$key] !== $sums[$key]) {
                throw ValidationException::withMessages(['total' => 'The provider total does not match the summed daily rows.']);
            }
        }

        if (! BigDecimal::of($payload['total']['cost_usd'])->isEqualTo($cost)) {
            throw ValidationException::withMessages(['total' => 'The provider total cost does not match the summed daily rows.']);
        }
    }
}
