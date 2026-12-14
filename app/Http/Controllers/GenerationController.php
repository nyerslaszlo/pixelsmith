<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Credits\CreditBalanceService;
use App\Services\Generations\GenerationFormOptions;
use App\Services\Generations\SubmitGeneration;
use App\Services\Pricing\GenerationInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    /** Generations shown per page in History. */
    private const int GENERATIONS_PER_PAGE = 15;

    public function index(Request $request): Response
    {
        $generations = Generation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestBackgroundJob', 'retryOf', 'creditReservation'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::GENERATIONS_PER_PAGE)
            ->through(fn (Generation $generation): array => GenerationResource::make($generation)->resolve());

        return Inertia::render('Generations/Index', [
            'generations' => $generations,
        ]);
    }

    public function show(Request $request, Generation $generation): Response
    {
        abort_unless($request->user()->can('view', $generation), 404);
        $generation->load(['latestBackgroundJob', 'retryOf', 'creditReservation']);

        $includeDiagnostics = $request->user()->can('viewDiagnostics', $generation);
        $unmatchedWebhookEvents = collect();

        if ($includeDiagnostics) {
            $generation->load([
                'user',
                'backgroundJobs' => fn ($query) => $query->orderBy('id'),
                'webhookEvents' => fn ($query) => $query->orderByDesc('id'),
            ]);
            $unmatchedWebhookEvents = WebhookEvent::query()
                ->whereNull('generation_id')
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        return Inertia::render('Generations/Show', [
            'generation' => (new GenerationResource(
                $generation,
                includeDiagnostics: $includeDiagnostics,
                unmatchedWebhookEvents: $unmatchedWebhookEvents,
            ))->resolve(),
        ]);
    }

    public function create(Request $request, GenerationFormOptions $options, CreditBalanceService $creditBalances): Response
    {
        return Inertia::render('Generate', [
            ...$options->toArray(),
            'creditBalance' => $creditBalances->forUser($request->user())->toArray(),
            'creditPack' => $creditBalances->pack(),
        ]);
    }

    public function store(StoreGenerationRequest $request, SubmitGeneration $submit): RedirectResponse
    {
        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string, quote_token: string} $input */
        $input = $request->validated();
        $generation = $submit->submit(
            $request->user(),
            GenerationInput::fromArray($input),
            $input['submission_uuid'],
            $input['quote_token'],
        );

        return redirect()->route('generations.show', $generation);
    }
}
