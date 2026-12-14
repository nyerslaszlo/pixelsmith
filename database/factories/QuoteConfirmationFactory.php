<?php

namespace Database\Factories;

use App\Models\QuoteConfirmation;
use App\Models\User;
use App\Services\Pricing\GenerationInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<QuoteConfirmation> */
class QuoteConfirmationFactory extends Factory
{
    protected $model = QuoteConfirmation::class;

    /** @return array{token: string, user_id: UserFactory, input_hash: string, quote: array{currency: string, markup_percentage: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, estimates: array{minimum: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}, nominal: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}, maximum: array{tokens: array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}, provider_cost: string, user_charge: string}}}, expires_at: CarbonImmutable} */
    public function definition(): array
    {
        $charge = [
            'tokens' => [
                'input_text_tokens' => 0,
                'input_image_tokens' => 0,
                'output_tokens' => 0,
                'reasoning_tokens' => 0,
            ],
            'provider_cost' => '0.000000000',
            'user_charge' => '0.000000000',
        ];

        return [
            'token' => Str::uuid()->toString(),
            'user_id' => User::factory(),
            'input_hash' => hash('sha256', 'factory-input'),
            'quote' => [
                'currency' => 'usd',
                'markup_percentage' => '25.00',
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'estimates' => [
                    'minimum' => $charge,
                    'nominal' => $charge,
                    'maximum' => $charge,
                ],
            ],
            'expires_at' => now()->addMinutes(10),
        ];
    }

    public function forInput(GenerationInput $input): self
    {
        return $this->state([
            'input_hash' => QuoteConfirmation::inputHash($input),
        ]);
    }

    public function expired(): self
    {
        return $this->state([
            'expires_at' => now()->subSecond(),
        ]);
    }
}
