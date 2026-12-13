<?php

use App\Models\ApplicationSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

/**
 * @return array<string, mixed>
 */
function generationQuotePricingPayload(): array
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
                'low' => [
                    '1024x1024' => 280,
                    '1536x1024' => 420,
                    '1024x1536' => 420,
                ],
                'medium' => [
                    '1024x1024' => 1100,
                    '1536x1024' => 1650,
                    '1024x1536' => 1650,
                ],
                'high' => [
                    '1024x1024' => 4300,
                    '1536x1024' => 6450,
                    '1024x1536' => 6450,
                ],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

function fakeGenerationQuotePricing(): void
{
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(generationQuotePricingPayload()),
    ]);
}

test('a quote returns documented exact estimates with pricing and markup snapshots', function () {
    fakeGenerationQuotePricing();
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [
                'https://example.com/first.png',
                'https://example.com/second.png',
            ],
        ])
        ->assertOk()
        ->assertExactJson([
            'currency' => 'usd',
            'markup_percentage' => '25.000000000',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'estimates' => [
                'minimum' => [
                    'tokens' => [
                        'input_text_tokens' => 85,
                        'input_image_tokens' => 1530,
                        'output_tokens' => 6450,
                        'reasoning_tokens' => 1000,
                    ],
                    'provider_cost' => '0.286225000',
                    'user_charge' => '0.357781250',
                ],
                'nominal' => [
                    'tokens' => [
                        'input_text_tokens' => 100,
                        'input_image_tokens' => 1530,
                        'output_tokens' => 6450,
                        'reasoning_tokens' => 4500,
                    ],
                    'provider_cost' => '0.330050000',
                    'user_charge' => '0.412562500',
                ],
                'maximum' => [
                    'tokens' => [
                        'input_text_tokens' => 115,
                        'input_image_tokens' => 1530,
                        'output_tokens' => 6450,
                        'reasoning_tokens' => 8000,
                    ],
                    'provider_cost' => '0.373875000',
                    'user_charge' => '0.467343750',
                ],
            ],
        ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://pixelforge.promptedit.dev/v1/pricing'
        && ! $request->hasHeader('Authorization'));
});

test('quotes cover every documented size and quality with conservative fractional text bounds', function (string $size, string $quality, int $outputTokens, int $reasoningTokens, string $nominalCost) {
    fakeGenerationQuotePricing();
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => 'a',
            'size' => $size,
            'quality' => $quality,
        ])
        ->assertOk()
        ->assertJsonPath('estimates.minimum.tokens.input_text_tokens', 0)
        ->assertJsonPath('estimates.nominal.tokens.input_text_tokens', 1)
        ->assertJsonPath('estimates.maximum.tokens.input_text_tokens', 2)
        ->assertJsonPath('estimates.nominal.tokens.output_tokens', $outputTokens)
        ->assertJsonPath('estimates.nominal.tokens.reasoning_tokens', $reasoningTokens)
        ->assertJsonPath('estimates.nominal.provider_cost', $nominalCost)
        ->assertJsonPath('estimates.nominal.user_charge', $nominalCost);
})->with([
    'low square' => ['1024x1024', 'low', 280, 250, '0.014330000'],
    'low landscape' => ['1536x1024', 'low', 420, 250, '0.019930000'],
    'low portrait' => ['1024x1536', 'low', 420, 250, '0.019930000'],
    'medium square' => ['1024x1024', 'medium', 1100, 1100, '0.057755000'],
    'medium landscape' => ['1536x1024', 'medium', 1650, 1100, '0.079755000'],
    'medium portrait' => ['1024x1536', 'medium', 1650, 1100, '0.079755000'],
    'high square' => ['1024x1024', 'high', 4300, 4500, '0.228255000'],
    'high landscape' => ['1536x1024', 'high', 6450, 4500, '0.314255000'],
    'high portrait' => ['1024x1536', 'high', 6450, 4500, '0.314255000'],
]);

test('prompt token estimates count unicode characters rather than bytes', function () {
    fakeGenerationQuotePricing();
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => '🎨🎨🎨🎨',
            'size' => '1024x1024',
            'quality' => 'low',
        ])
        ->assertOk()
        ->assertJsonPath('estimates.nominal.tokens.input_text_tokens', 1);
});

test('only the final user charge is rounded half up to nine decimals', function () {
    $pricing = generationQuotePricingPayload();
    $pricing['rates']['input_text_tokens'] = '0.001';
    $pricing['tokens']['output']['low']['1024x1024'] = 0;
    $pricing['tokens']['reasoning']['low'] = ['min' => 0, 'max' => 0];
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response($pricing),
    ]);
    ApplicationSetting::current()->update(['markup_percentage' => '50']);
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => 'a',
            'size' => '1024x1024',
            'quality' => 'low',
        ])
        ->assertOk()
        ->assertJsonPath('estimates.nominal.provider_cost', '0.000000001')
        ->assertJsonPath('estimates.nominal.user_charge', '0.000000002')
        ->assertJsonPath('estimates.maximum.provider_cost', '0.000000002')
        ->assertJsonPath('estimates.maximum.user_charge', '0.000000003');
});

test('public provider pricing is cached briefly across quote requests', function () {
    $this->freezeTime();
    fakeGenerationQuotePricing();
    $user = User::factory()->create();
    $input = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();
    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();

    Http::assertSentCount(1);

    $this->travel(61)->seconds();

    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();

    Http::assertSentCount(2);
});

test('serialized cache stores can reuse provider pricing across requests', function () {
    config(['cache.default' => 'file']);
    Cache::flush();
    fakeGenerationQuotePricing();
    $user = User::factory()->create();
    $input = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();
    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();

    Http::assertSentCount(1);
    Cache::flush();
});

test('provider pricing failures return a safe retry response', function (string $failure) {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => $failure === 'connection'
            ? Http::failedConnection()
            : Http::response($failure === 'malformed' ? ['unexpected' => true] : [], 503),
    ]);
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => 'A lighthouse at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
        ])
        ->assertServiceUnavailable()
        ->assertHeader('Retry-After', '5')
        ->assertExactJson([
            'message' => 'Pricing is temporarily unavailable. Try again.',
        ]);
})->with(['server error', 'malformed response', 'connection']);

test('a failed pricing request can be retried without caching the failure', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::sequence()
            ->push([], 503)
            ->push(generationQuotePricingPayload()),
    ]);
    $user = User::factory()->create();
    $input = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    actingAs($user)->postJson(route('generations.quote'), $input)->assertServiceUnavailable();
    actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();

    Http::assertSentCount(2);
});

test('quote input requires a prompt size and quality', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['prompt', 'size', 'quality']);

    Http::assertNothingSent();
});

test('quote input rejects invalid generation fields', function (array $input, string $field) {
    $user = User::factory()->create();
    $valid = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
        'reference_images' => [],
    ];

    actingAs($user)
        ->postJson(route('generations.quote'), array_replace($valid, $input))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Http::assertNothingSent();
})->with([
    'prompt over four thousand characters' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
    'prompt is not a string' => [['prompt' => ['invalid']], 'prompt'],
    'unknown size' => [['size' => '2048x2048'], 'size'],
    'unknown quality' => [['quality' => 'ultra'], 'quality'],
    'reference images is not an array' => [['reference_images' => 'https://example.com/image.png'], 'reference_images'],
    'more than four reference images' => [['reference_images' => array_fill(0, 5, 'https://example.com/image.png')], 'reference_images'],
    'non http reference image' => [['reference_images' => ['ftp://example.com/image.png']], 'reference_images.0'],
    'malformed reference image' => [['reference_images' => ['not-a-url']], 'reference_images.0'],
]);

test('a prompt of four thousand characters and four http references are accepted', function () {
    fakeGenerationQuotePricing();
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('generations.quote'), [
            'prompt' => str_repeat('é', 4000),
            'size' => '1024x1536',
            'quality' => 'high',
            'reference_images' => [
                'https://example.com/one.png',
                'http://example.com/two.png',
                'https://example.com/three.png',
                'https://example.com/four.png',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('estimates.nominal.tokens.input_text_tokens', 1000)
        ->assertJsonPath('estimates.nominal.tokens.input_image_tokens', 3060);
});

test('guests cannot request quotes', function () {
    $this->postJson(route('generations.quote'), [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ])->assertUnauthorized();

    Http::assertNothingSent();
});

test('quotes are limited to sixty per user per minute', function () {
    fakeGenerationQuotePricing();
    $user = User::factory()->create();
    $input = [
        'prompt' => 'A lighthouse at dawn',
        'size' => '1024x1024',
        'quality' => 'medium',
    ];

    for ($attempt = 0; $attempt < 60; $attempt++) {
        actingAs($user)->postJson(route('generations.quote'), $input)->assertOk();
    }

    actingAs($user)->postJson(route('generations.quote'), $input)->assertTooManyRequests();

    actingAs(User::factory()->create())
        ->postJson(route('generations.quote'), $input)
        ->assertOk();

    Http::assertSentCount(1);
});
