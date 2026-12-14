<?php

use App\Enums\BackgroundJobType;
use App\Enums\CreditEntryKind;
use App\Enums\GenerationStatus;
use App\Jobs\ReconcileGenerationJob;
use App\Jobs\SubmitGenerationJob;
use App\Models\ApplicationSetting;
use App\Models\BackgroundJob;
use App\Models\CreditEntry;
use App\Models\CreditReservation;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credits\CreditBalanceService;
use App\Services\Generations\MergeProviderGeneration;
use App\Services\Generations\SubmitGeneration;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pricing\GenerationInput;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../../Fixtures/pixelforge.php';

/** @return array{prompt: string, size: string, quality: string, reference_images: list<string>, submission_uuid: string} */
function reservationSubmissionInput(?string $submissionUuid = null): array
{
    return [
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => [
            'https://example.com/first.png',
            'https://example.com/second.png',
        ],
        'submission_uuid' => $submissionUuid ?? '7d0bca1e-fc0f-4c0b-a75f-1f0eb4133ad7',
    ];
}

/** @return array{id: string, object: string, type: string, created_at: string, data: array{object: array<string, mixed>}} */
function reservationGenerationEvent(Generation $generation, string $status, string $eventId): array
{
    $succeeded = $status === 'succeeded';

    return [
        'id' => $eventId,
        'object' => 'event',
        'type' => 'generation.'.$status,
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => [
            'id' => 'gen_'.$generation->uuid,
            'object' => 'generation',
            'status' => $status,
            'metadata' => ['pixelsmith_generation_uuid' => $generation->uuid],
            'image_url' => $succeeded ? 'https://pixelforge.example/signed-result.png' : null,
            'image_url_expires_at' => $succeeded ? '2026-11-05T14:03:29Z' : null,
            'usage' => $succeeded ? [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ] : null,
            'rates' => pixelforgePricingPayload()['rates'],
            'error' => $status === 'failed' ? ['code' => 'generation_failed'] : null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => $status === 'queued' ? null : '2026-11-04T14:03:13Z',
            'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-11-04T14:03:29Z' : null,
        ]],
    ];
}

/** @param array{id: string, type: string} $event */
function postReservationWebhook(TestCase $test, array $event): TestResponse
{
    $timestamp = now()->timestamp;
    $body = json_encode($event, JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'test-webhook-secret');

    return $test->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
        'HTTP_PIXELFORGE_EVENT_TYPE' => $event['type'],
        'HTTP_PIXELFORGE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
    ], $body);
}

function cleanupReservationRace(int $userId): void
{
    ApplicationSetting::current()->update(['markup_percentage' => '0']);
    DB::table('jobs')->delete();
    DB::table('background_jobs')->where('user_id', $userId)->delete();
    DB::table('credit_reservations')->where('user_id', $userId)->delete();
    DB::table('credit_entries')->where('user_id', $userId)->delete();
    DB::table('quote_confirmations')->where('user_id', $userId)->delete();
    DB::table('generations')->where('user_id', $userId)->delete();
    DB::table('users')->where('id', $userId)->delete();
}

function reserveThroughHttp(User $user): Generation
{
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    CreditEntry::factory()->for($user)->create(['amount' => '1.000000000']);
    $input = confirmPixelforgeQuote($user, reservationSubmissionInput());
    actingAs($user)->post(route('generations.store'), $input)->assertRedirect();

    return Generation::query()->sole();
}

test('quotes expose exact maximum affordability without changing credits or creating generations', function (string $purchaseAmount, bool $affordable) {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => $purchaseAmount]);

    actingAs($user)
        ->postJson(route('generations.quote'), reservationSubmissionInput())
        ->assertOk()
        ->assertJson([
            'available_credits' => $purchaseAmount,
            'reserved_credits' => '0.000000000',
            'required_maximum_credits' => '0.467343750',
            'affordable' => $affordable,
        ]);

    expect(Generation::query()->count())->toBe(0);
    expect(CreditEntry::query()->count())->toBe(1);
    expect(CreditReservation::query()->count())->toBe(0);
    Http::assertSentCount(1);
})->with([
    'exact maximum' => ['0.467343750', true],
    'one nanodollar short' => ['0.467343749', false],
]);

test('an exactly affordable submission atomically creates its generation and maximum reservation', function () {
    config()->set('pixelforge.api_key', 'reservation-fingerprint-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => '0.467343750']);
    $input = confirmPixelforgeQuote($user, reservationSubmissionInput());

    actingAs($user)->post(route('generations.store'), $input)->assertRedirect();

    $generation = Generation::query()->sole();
    expect($generation->provider_fingerprint)->toMatch('/^[a-f0-9]{64}$/');
    expect($generation->provider_fingerprint)->not->toContain('reservation-fingerprint-key');
    $this->assertDatabaseHas('credit_reservations', [
        'generation_id' => $generation->id,
        'user_id' => $user->id,
        'maximum_amount' => '0.467343750',
        'actual_amount' => null,
        'state' => 'active',
        'settled_at' => null,
        'released_at' => null,
    ]);
    expect(BackgroundJob::query()->count())->toBe(1);
    Queue::assertPushed(SubmitGenerationJob::class, 1);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.reserved', '0.467343750')
        ->where('creditBalance.available', '0.000000000')
        ->where('recentGenerations.0.reservation.state', 'active')
        ->where('recentGenerations.0.reservation.maximum_amount', '0.467343750')
    );
    actingAs($user)->get(route('generations.index'))->assertInertia(fn (Assert $page) => $page
        ->where('generations.data.0.reservation.state', 'active')
        ->where('generations.data.0.reservation.maximum_amount', '0.467343750')
    );
    actingAs($user)->get(route('generations.show', $generation))->assertInertia(fn (Assert $page) => $page
        ->where('generation.reservation.state', 'active')
        ->where('generation.reservation.maximum_amount', '0.467343750')
        ->where('generation.reservation.actual_amount', null)
    );
});

test('PostgreSQL permits only one reservation for a generation', function () {
    $reservation = CreditReservation::factory()->create();

    expect(fn () => CreditReservation::factory()->for($reservation->generation)->for($reservation->user)->create())
        ->toThrow(QueryException::class);
});

test('submission one nanodollar short rejects safely before persistence dispatch or provider submission', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => '0.467343749']);
    $input = confirmPixelforgeQuote($user, reservationSubmissionInput());

    actingAs($user)
        ->from(route('generations.create'))
        ->post(route('generations.store'), $input)
        ->assertRedirect(route('generations.create'))
        ->assertSessionHasErrors('submission');

    expect(Generation::query()->count())->toBe(0);
    expect(BackgroundJob::query()->count())->toBe(0);
    $this->assertDatabaseCount('credit_reservations', 0);
    Queue::assertNothingPushed();
    Http::assertSentCount(1);
});

test('success settles actual charge once and releases the unused hold across duplicate and late events', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $generation = reserveThroughHttp($user);

    postReservationWebhook($this, reservationGenerationEvent($generation, 'succeeded', 'evt_reservation_success'))->assertOk();
    postReservationWebhook($this, reservationGenerationEvent($generation, 'succeeded', 'evt_reservation_success_different_id'))->assertOk();
    postReservationWebhook($this, reservationGenerationEvent($generation, 'processing', 'evt_reservation_late_processing'))->assertOk();

    $reservation = CreditReservation::query()->whereBelongsTo($generation)->sole();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
    expect($generation->actual_user_charge)->toBe('0.381887500');
    expect($reservation->state->value)->toBe('settled');
    expect($reservation->actual_amount)->toBe('0.381887500');
    expect($reservation->settled_at)->not->toBeNull();
    expect($reservation->released_at)->not->toBeNull();
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(1);
    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge',
        'amount' => '-0.381887500',
    ]);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.charged', '0.381887500')
        ->where('creditBalance.reserved', '0.000000000')
        ->where('creditBalance.available', '0.618112500')
    );
});

test('an authoritative success to failure correction appends one charge reversal and restores available credits', function () {
    config()->set('pixelforge.api_key', 'test-key');
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class, ReconcileGenerationJob::class]);
    $user = User::factory()->create();
    $generation = reserveThroughHttp($user);
    postReservationWebhook($this, reservationGenerationEvent($generation, 'succeeded', 'evt_conflict_original_success'))->assertOk();
    $conflict = reservationGenerationEvent($generation, 'failed', 'evt_conflict_authoritative_failure');
    postReservationWebhook($this, $conflict)->assertOk();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/'.$conflict['data']['object']['id'] => Http::response($conflict['data']['object']),
    ]);
    $reconciliation = BackgroundJob::query()->where('type', BackgroundJobType::Reconciliation)->sole();

    (new ReconcileGenerationJob($reconciliation->id, resolveTerminalConflict: true))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );
    (new ReconcileGenerationJob($reconciliation->id, resolveTerminalConflict: true))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );
    postReservationWebhook($this, reservationGenerationEvent($generation, 'failed', 'evt_conflict_duplicate_failure'))->assertOk();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed);
    expect($generation->actual_user_charge)->toBe('0.000000000');
    $reservation = CreditReservation::query()->whereBelongsTo($generation)->sole();
    expect($reservation->state->value)->toBe('released');
    expect($reservation->actual_amount)->toBe('0.000000000');
    expect($reservation->settled_at)->toBeNull();
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(1);
    expect(CreditEntry::query()->where('kind', CreditEntryKind::ChargeReversal)->count())->toBe(1);
    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge',
        'amount' => '-0.381887500',
    ]);
    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge_reversal',
        'amount' => '0.381887500',
    ]);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.charged', '0.000000000')
        ->where('creditBalance.reserved', '0.000000000')
        ->where('creditBalance.available', '1.000000000')
    );
});

test('an authoritative failure to success correction appends one actual charge and settles the released reservation', function () {
    config()->set('pixelforge.api_key', 'test-key');
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class, ReconcileGenerationJob::class]);
    $user = User::factory()->create();
    $generation = reserveThroughHttp($user);
    postReservationWebhook($this, reservationGenerationEvent($generation, 'failed', 'evt_conflict_original_failure'))->assertOk();
    $conflict = reservationGenerationEvent($generation, 'succeeded', 'evt_conflict_authoritative_success');
    postReservationWebhook($this, $conflict)->assertOk();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/'.$conflict['data']['object']['id'] => Http::response($conflict['data']['object']),
    ]);
    $reconciliation = BackgroundJob::query()->where('type', BackgroundJobType::Reconciliation)->sole();

    (new ReconcileGenerationJob($reconciliation->id, resolveTerminalConflict: true))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );
    (new ReconcileGenerationJob($reconciliation->id, resolveTerminalConflict: true))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );
    postReservationWebhook($this, reservationGenerationEvent($generation, 'succeeded', 'evt_conflict_duplicate_success'))->assertOk();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
    expect($generation->actual_user_charge)->toBe('0.381887500');
    $reservation = CreditReservation::query()->whereBelongsTo($generation)->sole();
    expect($reservation->state->value)->toBe('settled');
    expect($reservation->actual_amount)->toBe('0.381887500');
    expect($reservation->settled_at)->not->toBeNull();
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(1);
    expect(CreditEntry::query()->where('kind', CreditEntryKind::ChargeReversal)->count())->toBe(0);
    $this->assertDatabaseHas('credit_entries', [
        'generation_id' => $generation->id,
        'kind' => 'charge',
        'amount' => '-0.381887500',
    ]);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.charged', '0.381887500')
        ->where('creditBalance.reserved', '0.000000000')
        ->where('creditBalance.available', '0.618112500')
    );
});

test('failure releases the full reservation and leaves a zero charge without a charge entry', function () {
    $this->freezeTime();
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $generation = reserveThroughHttp($user);

    postReservationWebhook($this, reservationGenerationEvent($generation, 'failed', 'evt_reservation_failure'))->assertOk();
    postReservationWebhook($this, reservationGenerationEvent($generation, 'failed', 'evt_reservation_failure_different_id'))->assertOk();

    $reservation = CreditReservation::query()->whereBelongsTo($generation)->sole();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed);
    expect($generation->actual_user_charge)->toBe('0.000000000');
    expect($reservation->state->value)->toBe('released');
    expect($reservation->actual_amount)->toBe('0.000000000');
    expect($reservation->settled_at)->toBeNull();
    expect($reservation->released_at)->not->toBeNull();
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(0);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.charged', '0.000000000')
        ->where('creditBalance.reserved', '0.000000000')
        ->where('creditBalance.available', '1.000000000')
    );
});

test('an insufficient user can purchase the exact requirement and recover with a fresh affordable quote', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    config()->set('credits.pack.amount', '0.467343750');
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    $input = reservationSubmissionInput();

    actingAs($user)->postJson(route('generations.quote'), $input)
        ->assertOk()
        ->assertJson(['affordable' => false, 'available_credits' => '0.000000000']);
    actingAs($user)->post(route('credit-purchases.store'), [
        'idempotency_uuid' => '00000000-0000-4000-8000-000000000100',
    ])->assertSessionHasNoErrors();
    $confirmation = confirmPixelforgeQuote($user, $input);

    actingAs($user)->post(route('generations.store'), $confirmation)->assertRedirect();

    expect(Generation::query()->count())->toBe(1);
    expect(CreditReservation::query()->count())->toBe(1);
    expect(app(CreditBalanceService::class)->forUser($user)->available)->toBe('0.000000000');
});

test('a permanent submission failure releases its hold through the queued job boundary', function () {
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::response([
            'error' => ['code' => 'content_policy_violation'],
        ], 422),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $generation = reserveThroughHttp($user);

    (new SubmitGenerationJob($generation->backgroundJobs()->sole()->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed);
    expect($generation->actual_user_charge)->toBe('0.000000000');
    expect(CreditReservation::query()->whereBelongsTo($generation)->sole()->state->value)->toBe('released');
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.charged', '0.000000000')
        ->where('creditBalance.reserved', '0.000000000')
        ->where('creditBalance.available', '1.000000000')
    );
});

test('ambiguous submission recovery keeps its hold until reconciliation reaches authoritative success', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    $user = User::factory()->create();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
        'https://pixelforge.promptedit.dev/v1/generations' => Http::failedConnection(),
    ]);
    Queue::fake([SubmitGenerationJob::class, ReconcileGenerationJob::class]);
    $generation = reserveThroughHttp($user);
    $submission = $generation->backgroundJobs()->sole();

    (new SubmitGenerationJob($submission->id))->withFakeQueueInteractions()->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
    expect(CreditReservation::query()->whereBelongsTo($generation)->sole()->state->value)->toBe('active');

    $provider = reservationGenerationEvent($generation, 'succeeded', 'evt_ambiguous_recovery')['data']['object'];
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/'.$provider['id'] => Http::response($provider),
    ]);
    $generation->update(['provider_id' => $provider['id']]);
    $reconciliation = BackgroundJob::factory()->for($generation)->for($user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    (new ReconcileGenerationJob($reconciliation->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
    expect(CreditReservation::query()->whereBelongsTo($generation)->sole()->state->value)->toBe('settled');
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(1);
});

test('stalled processing keeps the reservation active during reconciliation', function () {
    $this->freezeTime();
    config()->set('pixelforge.api_key', 'test-key');
    Http::preventStrayRequests();
    $generation = Generation::factory()->create([
        'provider_id' => 'gen_stalled_reservation',
        'status' => GenerationStatus::Processing,
        'accepted_at' => now()->subSeconds(301),
    ]);
    CreditReservation::factory()->for($generation)->for($generation->user)->create([
        'maximum_amount' => $generation->maximum_user_charge,
    ]);
    CreditEntry::factory()->for($generation->user)->create(['amount' => '1.000000000']);
    $provider = reservationGenerationEvent($generation, 'processing', 'evt_stalled_processing')['data']['object'];
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/generations/gen_stalled_reservation' => Http::response($provider),
    ]);
    Queue::fake([ReconcileGenerationJob::class]);
    $reconciliation = BackgroundJob::factory()->for($generation)->for($generation->user)->create([
        'type' => BackgroundJobType::Reconciliation,
    ]);

    (new ReconcileGenerationJob($reconciliation->id))->handle(
        app(PixelforgeClient::class),
        app(MergeProviderGeneration::class),
    );

    expect($generation->refresh()->stalled)->toBeTrue();
    expect(CreditReservation::query()->whereBelongsTo($generation)->sole()->state->value)->toBe('active');
    expect(CreditEntry::query()->where('kind', CreditEntryKind::Charge)->count())->toBe(0);
});

test('a confirmed retry uses a fresh quote and reservation without changing the released original', function () {
    config()->set('pixelforge.webhook_secret', 'test-webhook-secret');
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    Queue::fake([SubmitGenerationJob::class]);
    $user = User::factory()->create();
    $original = reserveThroughHttp($user);
    postReservationWebhook($this, reservationGenerationEvent($original, 'failed', 'evt_retry_released_original'))->assertOk();
    $originalBefore = $original->fresh()->toArray();
    $originalReservationBefore = CreditReservation::query()->whereBelongsTo($original)->sole()->toArray();
    $freshInput = reservationSubmissionInput('00000000-0000-4000-8000-000000000013');
    $freshQuote = confirmPixelforgeQuote($user, $freshInput);

    actingAs($user)
        ->post(route('generations.retry.store', $original), $freshQuote)
        ->assertRedirect();

    $retry = Generation::query()->whereKeyNot($original->id)->sole();
    expect($retry->retry_of_generation_id)->toBe($original->id);
    expect(CreditReservation::query()->whereBelongsTo($retry)->sole()->state->value)->toBe('active');
    expect($original->fresh()->toArray())->toEqual($originalBefore);
    expect(CreditReservation::query()->whereBelongsTo($original)->sole()->toArray())->toEqual($originalReservationBefore);
    actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('creditBalance.reserved', '0.467343750')
        ->where('creditBalance.available', '0.532656250')
    );
});

test('concurrent submissions serialize on the user balance and cannot collectively overspend', function () {
    DB::connection()->commit();
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => '0.467343750']);
    $first = confirmPixelforgeQuote($user, reservationSubmissionInput('00000000-0000-4000-8000-000000000101'));
    $second = confirmPixelforgeQuote($user, reservationSubmissionInput('00000000-0000-4000-8000-000000000102'));
    $userId = $user->id;

    try {
        $tasks = [];
        foreach ([$first, $second] as $input) {
            /** @var Closure $task */
            $task = Closure::bind(static function () use ($userId, $input): bool {
                config()->set('queue.default', 'database');

                try {
                    app(SubmitGeneration::class)->submit(
                        User::query()->findOrFail($userId),
                        GenerationInput::fromArray($input),
                        $input['submission_uuid'],
                        $input['quote_token'],
                    );

                    return true;
                } catch (ValidationException) {
                    return false;
                }
            }, null, null);
            $tasks[] = $task;
        }

        $results = Concurrency::driver('process')->run($tasks, timeout: 20);
        sort($results);

        expect($results)->toBe([false, true]);
        expect(Generation::query()->where('user_id', $userId)->count())->toBe(1);
        expect(CreditReservation::query()->where('user_id', $userId)->count())->toBe(1);
        $balance = app(CreditBalanceService::class)->forUser($user->fresh());
        expect($balance->reserved)->toBe('0.467343750');
        expect($balance->available)->toBe('0.000000000');
    } finally {
        cleanupReservationRace($userId);
        DB::connection()->beginTransaction();
    }
});

test('a purchase and submission racing for the same balance never overspend either ordering', function () {
    DB::connection()->commit();
    Http::preventStrayRequests();
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgePricingPayload()),
    ]);
    ApplicationSetting::current()->update(['markup_percentage' => '25']);
    config()->set('credits.pack.amount', '0.233671875');
    $user = User::factory()->create();
    CreditEntry::factory()->for($user)->create(['amount' => '0.233671875']);
    $input = confirmPixelforgeQuote($user, reservationSubmissionInput('00000000-0000-4000-8000-000000000103'));
    $userId = $user->id;

    try {
        /** @var Closure $purchase */
        $purchase = Closure::bind(static function () use ($userId): string {
            config()->set('credits.pack.amount', '0.233671875');
            app(CreditBalanceService::class)->purchase(
                User::query()->findOrFail($userId),
                '00000000-0000-4000-8000-000000000104',
            );

            return 'purchased';
        }, null, null);
        /** @var Closure $submission */
        $submission = Closure::bind(static function () use ($userId, $input): string {
            config()->set('queue.default', 'database');

            try {
                app(SubmitGeneration::class)->submit(
                    User::query()->findOrFail($userId),
                    GenerationInput::fromArray($input),
                    $input['submission_uuid'],
                    $input['quote_token'],
                );

                return 'submitted';
            } catch (ValidationException) {
                return 'rejected';
            }
        }, null, null);

        $results = Concurrency::driver('process')->run([$purchase, $submission], timeout: 20);
        $balance = app(CreditBalanceService::class)->forUser($user->fresh());
        $generationCount = Generation::query()->where('user_id', $userId)->count();

        expect($results[0])->toBe('purchased');
        expect($results[1])->toBeIn(['submitted', 'rejected']);
        expect($generationCount)->toBe($results[1] === 'submitted' ? 1 : 0);
        expect($balance->purchased)->toBe('0.467343750');
        expect($balance->reserved)->toBe($results[1] === 'submitted' ? '0.467343750' : '0.000000000');
        expect($balance->available)->toBe($results[1] === 'submitted' ? '0.000000000' : '0.467343750');
    } finally {
        cleanupReservationRace($userId);
        DB::connection()->beginTransaction();
    }
});
