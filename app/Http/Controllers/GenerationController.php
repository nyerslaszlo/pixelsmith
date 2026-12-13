<?php

namespace App\Http\Controllers;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Generations\SubmitGeneration;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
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

        if ($request->user()->can('viewDiagnostics', $generation)) {
            $generation->load([
                'user',
                'backgroundJobs' => fn ($query) => $query->orderBy('id'),
                'webhookEvents' => fn ($query) => $query->orderByDesc('id'),
            ]);
        }

        return Inertia::render('Generations/Show', [
            'generation' => (new GenerationResource($generation, includeDiagnostics: true))->resolve(),
        ]);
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
