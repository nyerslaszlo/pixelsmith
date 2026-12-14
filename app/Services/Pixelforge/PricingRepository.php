<?php

namespace App\Services\Pixelforge;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pricing\PricingSchedule;
use App\Services\Pricing\PricingUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type PricingPayload from PricingSchedule
 */
class PricingRepository
{
    public function current(): PricingSchedule
    {
        /** @var PricingPayload $pricing */
        $pricing = Cache::remember(
            'pixelforge:public-pricing',
            (int) config('pixelforge.pricing_cache_seconds'),
            fn (): array => $this->fetch(),
        );

        return PricingSchedule::fromArray($pricing);
    }

    /**
     * @return PricingPayload
     */
    private function fetch(): array
    {
        try {
            $payload = Http::baseUrl((string) config('pixelforge.base_url'))
                ->acceptJson()
                ->connectTimeout((int) config('pixelforge.http.connect_timeout'))
                ->timeout((int) config('pixelforge.http.timeout'))
                ->get('/pricing')
                ->throw()
                ->json();

            /** @var PricingPayload $pricing */
            $pricing = Validator::make((array) $payload, $this->rules())->validate();

            return $pricing;
        } catch (ConnectionException|RequestException|ValidationException $exception) {
            throw new PricingUnavailable('Pixelforge pricing is unavailable.', previous: $exception);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(): array
    {
        $rules = [
            'object' => ['required', 'in:pricing'],
            'currency' => ['required', 'in:usd'],
            'unit' => ['required', 'in:per_1m_tokens'],
            'rates' => ['required', 'array'],
            'rates.input_text_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.input_image_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.output_tokens' => ['required', 'string', 'decimal:0,9'],
            'rates.reasoning_tokens' => ['required', 'string', 'decimal:0,9'],
            'tokens' => ['required', 'array'],
            'tokens.characters_per_text_token' => ['required', 'integer', 'min:1'],
            'tokens.text_token_variance' => ['required', 'numeric', 'gte:0', 'lte:1'],
            'tokens.per_reference_image' => ['required', 'integer', 'min:0'],
        ];

        foreach (GenerationQuality::cases() as $quality) {
            foreach (GenerationSize::cases() as $size) {
                $rules["tokens.output.{$quality->value}.{$size->value}"] = ['required', 'integer', 'min:0'];
            }

            $rules["tokens.reasoning.{$quality->value}.min"] = ['required', 'integer', 'min:0'];
            $rules["tokens.reasoning.{$quality->value}.max"] = ['required', 'integer', 'gte:tokens.reasoning.'.$quality->value.'.min'];
        }

        return $rules;
    }
}
