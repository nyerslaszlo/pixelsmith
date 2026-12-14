<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Generations\SubmitGeneration;
use App\Services\Pricing\GenerationInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GenerationController extends Controller
{
    public function store(StoreGenerationRequest $request, SubmitGeneration $submit): RedirectResponse
    {
        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string, quote_token: string} $input */
        $input = $request->validated();
        $submit->submit(
            $request->user(),
            GenerationInput::fromArray($input),
            $input['submission_uuid'],
            $input['quote_token'],
        );

        return redirect()->route('dashboard');
    }

    public function diagnostics(Request $request, Generation $generation): JsonResponse
    {
        abort_unless($request->user()->can('viewDiagnostics', $generation), 403);

        $generation->load([
            'user',
            'latestBackgroundJob',
            'retryOf',
            'creditReservation',
            'backgroundJobs' => fn ($query) => $query->orderBy('id'),
            'webhookEvents' => fn ($query) => $query->orderByDesc('id'),
        ]);

        $unmatchedWebhookEvents = WebhookEvent::query()
            ->whereNull('generation_id')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'generation' => (new GenerationResource(
                $generation,
                includeDiagnostics: true,
                unmatchedWebhookEvents: $unmatchedWebhookEvents,
            ))->resolve(),
        ]);
    }
}
