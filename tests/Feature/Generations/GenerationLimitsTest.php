<?php

use App\Enums\BackgroundJobStatus;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../../Fixtures/pixelforge.php';

test('a user is limited to ten submissions per minute with an actionable rejection', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 10);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    config()->set('pixelforge.limits.accepted_per_user_per_day', 100);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 10; $attempt++) {
        actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors([
            'submission' => 'You have submitted too many generations. Try again in 60 seconds.',
        ]);

    expect(Generation::query()->count())->toBe(10)
        ->and(BackgroundJob::query()->count())->toBe(10);
    Queue::assertPushed(SubmitGenerationJob::class, 10);
    Http::assertSentCount(1);
});

test('the application is limited to thirty submissions per minute', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 30);
    config()->set('pixelforge.limits.active_per_user', 100);
    config()->set('pixelforge.limits.accepted_per_user_per_day', 100);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 30; $attempt++) {
        actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertSessionHasErrors([
            'submission' => 'The application is receiving too many generation requests. Try again in 60 seconds.',
        ]);

    expect(Generation::query()->count())->toBe(30);
    Queue::assertPushed(SubmitGenerationJob::class, 30);
});

test('a user cannot submit more than two active generations', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 2; $attempt++) {
        actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertSessionHasErrors([
            'submission' => 'You already have 2 active generations. Wait for one to finish before submitting another.',
        ]);

    expect(Generation::query()->count())->toBe(2);
    Queue::assertPushed(SubmitGenerationJob::class, 2);
});

test('a user is limited to fifty accepted generations per UTC day', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    Generation::factory()->for($user)->count(50)->create([
        'status' => GenerationStatus::Succeeded,
        'accepted_at' => now(),
    ]);

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertSessionHasErrors([
            'submission' => 'You have reached your daily generation limit. Try again after midnight UTC.',
        ]);

    expect(Generation::query()->count())->toBe(50);
    Queue::assertNothingPushed();
});

test('the application daily generation limit rejects new work safely', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    config()->set('pixelforge.limits.accepted_per_user_per_day', 100);
    config()->set('pixelforge.limits.accepted_per_application_per_day', 3);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    Generation::factory()->count(3)->create([
        'status' => GenerationStatus::Succeeded,
        'accepted_at' => now(),
    ]);

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertSessionHasErrors([
            'submission' => 'The application has reached its daily generation limit. Try again after midnight UTC.',
        ]);

    expect(Generation::query()->count())->toBe(3);
    Queue::assertNothingPushed();
});

test('only provider accepted work consumes the daily quota including accepted later failures', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    config()->set('pixelforge.limits.accepted_per_user_per_day', 1);
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Http::fakeSequence('https://pixelforge.promptedit.dev/v1/generations')
        ->push(['error' => ['code' => 'invalid_api_key']], 401)
        ->push([
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'failed',
            'rates' => pixelforgePricingPayload()['rates'],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'error' => ['code' => 'generation_failed'],
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ], 202);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();

    actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))->assertRedirect();
    $rejected = Generation::query()->sole();
    (new SubmitGenerationJob($rejected->backgroundJobs()->sole()->id))->handle(app(PixelforgeClient::class), app(MergeProviderGeneration::class));

    expect($rejected->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($rejected->accepted_at)->toBeNull();

    actingAs($user)->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))->assertRedirect();
    $acceptedFailure = Generation::query()->whereKeyNot($rejected->id)->sole();
    (new SubmitGenerationJob($acceptedFailure->backgroundJobs()->sole()->id))->handle(app(PixelforgeClient::class), app(MergeProviderGeneration::class));

    expect($acceptedFailure->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($acceptedFailure->accepted_at)->not->toBeNull();

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), confirmFundedPixelforgeQuote($user, pixelforgeSubmissionInput()))
        ->assertSessionHasErrors([
            'submission' => 'You have reached your daily generation limit. Try again after midnight UTC.',
        ]);

    expect(Generation::query()->count())->toBe(2);
    Queue::assertPushed(SubmitGenerationJob::class, 2);
    Http::assertSentCount(3);
});

test('a queued submission waits for global active-generation capacity without calling the provider', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.accepted_per_application_per_day', 100);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([], 202),
    ]);
    Queue::fake([SubmitGenerationJob::class]);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $queuedUser = User::factory()->create();
        actingAs($queuedUser)
            ->post(route('generations.store'), confirmFundedPixelforgeQuote($queuedUser, pixelforgeSubmissionInput()))
            ->assertRedirect();
    }

    $generation = Generation::query()->latest('id')->firstOrFail();
    $backgroundJob = $generation->backgroundJobs()->sole();
    (new SubmitGenerationJob($backgroundJob->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    $backgroundJob->refresh();
    expect($backgroundJob->status)->toBe(BackgroundJobStatus::Pending)
        ->and($backgroundJob->attempts)->toBe(0)
        ->and($backgroundJob->available_at?->toDateTimeString())->toBe(now()->addSeconds(5)->toDateTimeString())
        ->and($backgroundJob->progress)->toBeNull()
        ->and($generation->refresh()->provider_id)->toBeNull();
    Http::assertSentCount(1);
});
