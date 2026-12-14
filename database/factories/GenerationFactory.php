<?php

namespace Database\Factories;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\ProviderEnvironment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    protected $model = Generation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $tokens = [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 1100,
            'reasoning_tokens' => 1100,
        ];
        $rates = [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ];

        return [
            'uuid' => Str::uuid()->toString(),
            'user_id' => User::factory(),
            'submission_uuid' => Str::uuid()->toString(),
            'provider_fingerprint' => ProviderEnvironment::fingerprint(),
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => GenerationSize::Square,
            'quality' => GenerationQuality::Medium,
            'reference_images' => ['https://example.com/reference.png'],
            'status' => GenerationStatus::Queued,
            'quote_rates' => $rates,
            'markup_percentage' => '25.00',
            'minimum_tokens' => $tokens,
            'nominal_tokens' => $tokens,
            'maximum_tokens' => $tokens,
            'minimum_provider_cost' => '0.008000000',
            'nominal_provider_cost' => '0.009900000',
            'maximum_provider_cost' => '0.020000000',
            'minimum_user_charge' => '0.010000000',
            'nominal_user_charge' => '0.012375000',
            'maximum_user_charge' => '0.025000000',
        ];
    }
}
