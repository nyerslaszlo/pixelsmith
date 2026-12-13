<?php

namespace App\Http\Controllers;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Generations\SubmitGeneration;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\BackgroundJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pricing\GenerationInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $generations = Generation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestBackgroundJob', 'retryOf'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->through(fn (Generation $generation): array => GenerationResource::make($generation)->resolve());

        return Inertia::render('Generations/Index', [
            'generations' => $generations,
        ]);
    }

    public function show(Request $request, Generation $generation): Response
    {
        abort_unless($request->user()->can('view', $generation), 404);
        $generation->load(['latestBackgroundJob', 'retryOf']);
        $props = [
            'generation' => GenerationResource::make($generation)->resolve(),
        ];

        if ($request->user()->can('admin')) {
            $generation->load([
                'user',
                'backgroundJobs' => fn ($query) => $query->orderByDesc('id'),
                'webhookEvents' => fn ($query) => $query->orderByDesc('id'),
            ]);
            $props['diagnostics'] = $this->diagnostics($generation);
        }

        return Inertia::render('Generations/Show', $props);
    }

    /** @return array<string, mixed> */
    private function diagnostics(Generation $generation): array
    {
        $unmatched = WebhookEvent::query()
            ->whereNull('generation_id')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return [
            'owner' => [
                'name' => $generation->user->name,
                'email' => $generation->user->email,
            ],
            'provider_error_code' => $generation->provider_error_code,
            'background_jobs' => $generation->backgroundJobs
                ->map(fn (BackgroundJob $job): array => $this->backgroundJobDiagnostic($job))
                ->values()
                ->all(),
            'webhook_events' => $generation->webhookEvents
                ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                ->values()
                ->all(),
            'unmatched_webhook_events' => $unmatched
                ->map(fn (WebhookEvent $event): array => $this->webhookDiagnostic($event))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function backgroundJobDiagnostic(BackgroundJob $job): array
    {
        return [
            'id' => $job->id,
            'type' => $job->type->value,
            'status' => $job->status->value,
            'attempts' => $job->attempts,
            'progress' => $job->progress,
            'failure_code' => $job->failure_code,
            'failure_message' => $job->failure_message,
            'queued_at' => $job->queued_at->toJSON(),
            'available_at' => $job->available_at?->toJSON(),
            'started_at' => $job->started_at?->toJSON(),
            'finished_at' => $job->finished_at?->toJSON(),
            'failed_at' => $job->failed_at?->toJSON(),
        ];
    }

    /** @return array<string, mixed> */
    private function webhookDiagnostic(WebhookEvent $event): array
    {
        return [
            'id' => $event->id,
            'provider_event_id' => $event->provider_event_id,
            'type' => $event->type,
            'processing_state' => $event->processing_state,
            'processing_error' => $event->processing_error,
            'delivery_attempt' => $event->delivery_attempt,
            'signature_timestamp' => $event->signature_timestamp->toJSON(),
            'received_at' => $event->received_at->toJSON(),
            'processed_at' => $event->processed_at?->toJSON(),
        ];
    }

    public function create(): Response
    {
        return Inertia::render('Generate', [
            'sizes' => array_map(fn (GenerationSize $size): string => $size->value, GenerationSize::cases()),
            'qualities' => array_map(fn (GenerationQuality $quality): string => $quality->value, GenerationQuality::cases()),
            'maximumReferenceImages' => 4,
        ]);
    }

    public function store(StoreGenerationRequest $request, SubmitGeneration $submit): RedirectResponse
    {
        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string} $input */
        $input = $request->validated();
        $generation = $submit->handle(
            $request->user(),
            GenerationInput::fromArray($input),
            $input['submission_uuid'],
        );

        return redirect()->route('generations.show', $generation);
    }
}
