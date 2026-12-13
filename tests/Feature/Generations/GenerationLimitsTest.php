<?php

use App\Enums\BackgroundJobStatus;
use App\Generations\MergeProviderGeneration;
use App\Jobs\SubmitGeneration;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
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
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 10; $attempt++) {
        actingAs($user)->post(route('generations.store'), pixelforgeSubmissionInput())->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), pixelforgeSubmissionInput())
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors([
            'submission' => 'You have submitted too many generations. Try again in 60 seconds.',
        ]);

    expect(Generation::query()->count())->toBe(10)
        ->and(BackgroundJob::query()->count())->toBe(10);
    Queue::assertPushed(SubmitGeneration::class, 10);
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
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 30; $attempt++) {
        actingAs($user)->post(route('generations.store'), pixelforgeSubmissionInput())->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), pixelforgeSubmissionInput())
        ->assertSessionHasErrors([
            'submission' => 'The application is receiving too many generation requests. Try again in 60 seconds.',
        ]);

    expect(Generation::query()->count())->toBe(30);
    Queue::assertPushed(SubmitGeneration::class, 30);
});

test('a user cannot submit more than two active generations', function () {
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 2; $attempt++) {
        actingAs($user)->post(route('generations.store'), pixelforgeSubmissionInput())->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), pixelforgeSubmissionInput())
        ->assertSessionHasErrors([
            'submission' => 'You already have 2 active generations. Wait for one to finish before submitting another.',
        ]);

    expect(Generation::query()->count())->toBe(2);
    Queue::assertPushed(SubmitGeneration::class, 2);
});

test('a user is limited to fifty accepted generations per UTC day', function () {
    $this->freezeTime();
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 50; $attempt++) {
        actingAs($user)->post(route('generations.store'), pixelforgeSubmissionInput())->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), pixelforgeSubmissionInput())
        ->assertSessionHasErrors([
            'submission' => 'You have reached your daily generation limit. Try again after midnight UTC.',
        ]);

    expect(Generation::query()->count())->toBe(50);
    Queue::assertPushed(SubmitGeneration::class, 50);
});

test('the application daily generation limit rejects new work safely', function () {
    config()->set('pixelforge.limits.submissions_per_user_per_minute', 100);
    config()->set('pixelforge.limits.submissions_per_application_per_minute', 100);
    config()->set('pixelforge.limits.active_per_user', 100);
    config()->set('pixelforge.limits.accepted_per_user_per_day', 100);
    config()->set('pixelforge.limits.accepted_per_application_per_day', 3);
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGeneration::class]);
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        actingAs($user)->post(route('generations.store'), pixelforgeSubmissionInput())->assertRedirect();
    }

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), pixelforgeSubmissionInput())
        ->assertSessionHasErrors([
            'submission' => 'The application has reached its daily generation limit. Try again after midnight UTC.',
        ]);

    expect(Generation::query()->count())->toBe(3);
    Queue::assertPushed(SubmitGeneration::class, 3);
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
    Queue::fake([SubmitGeneration::class]);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        actingAs(User::factory()->create())
            ->post(route('generations.store'), pixelforgeSubmissionInput())
            ->assertRedirect();
    }

    $generation = Generation::query()->latest('id')->firstOrFail();
    $backgroundJob = $generation->backgroundJobs()->sole();
    (new SubmitGeneration($backgroundJob->id))->handle(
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
