<?php

use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * @return array{object: string, currency: string, unit: string, rates: array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}, tokens: array{characters_per_text_token: int, text_token_variance: float, per_reference_image: int, output: array{low: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}, medium: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}, high: array{'1024x1024': int, '1536x1024': int, '1024x1536': int}}, reasoning: array{low: array{min: int, max: int}, medium: array{min: int, max: int}, high: array{min: int, max: int}}}}
 */
function pixelforgePricingPayload(): array
{
    return [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

/** @return array{prompt: string, size: string, quality: string, reference_images: list<string>, submission_uuid: string} */
function pixelforgeSubmissionInput(?string $uuid = null): array
{
    return [
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
        'submission_uuid' => $uuid ?? Str::uuid()->toString(),
    ];
}

/**
 * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string}  $input
 * @return array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string, quote_token: string}
 */
function confirmPixelforgeQuote(User $user, array $input): array
{
    $quote = Pest\Laravel\actingAs($user)
        ->postJson(route('generations.quote'), $input)
        ->assertOk();

    return [
        ...$input,
        'quote_token' => $quote->json('quote_token'),
    ];
}

/**
 * Fund legacy submission tests while reserving new affordability boundaries for explicit test arrangement.
 *
 * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string}  $input
 * @return array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string, quote_token: string}
 */
function confirmFundedPixelforgeQuote(User $user, array $input): array
{
    if (! CreditEntry::query()->whereBelongsTo($user)->exists()) {
        CreditEntry::factory()->for($user)->create(['amount' => '1000000.000000000']);
    }

    return confirmPixelforgeQuote($user, $input);
}
