<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class FinancialReportRequest extends FormRequest
{
    /** Maximum inclusive UTC day range accepted by the report. */
    private const int MAX_INCLUSIVE_UTC_DAYS = 92;

    protected function prepareForValidation(): void
    {
        if (! $this->has('end_date')) {
            $this->merge(['end_date' => now('UTC')->toDateString()]);
        }

        if (! $this->has('start_date')) {
            $input = (string) $this->input('end_date');
            $endDate = CarbonImmutable::createFromFormat('!Y-m-d', $input);

            if ($endDate !== null && $endDate->format('Y-m-d') === $input) {
                $this->merge(['start_date' => $endDate->subDays(29)->toDateString()]);
            }
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'string', 'date_format:Y-m-d'],
            'end_date' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'user_id' => ['sometimes', 'integer', Rule::exists('users', 'id')],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['start_date', 'end_date'])) {
                    return;
                }

                $startDate = CarbonImmutable::createFromFormat('!Y-m-d', $this->safe()->string('start_date')->toString());
                $endDate = CarbonImmutable::createFromFormat('!Y-m-d', $this->safe()->string('end_date')->toString());

                if ($startDate->diffInDays($endDate) >= self::MAX_INCLUSIVE_UTC_DAYS) {
                    $validator->errors()->add('end_date', __('The selected date range cannot exceed :days inclusive UTC days.', [
                        'days' => self::MAX_INCLUSIVE_UTC_DAYS,
                    ]));
                }
            },
        ];
    }
}
