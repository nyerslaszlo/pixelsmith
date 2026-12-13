<?php

namespace App\Http\Controllers;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Generations\SubmitGeneration;
use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Pricing\GenerationInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationRetryController extends Controller
{
    public function store(StoreGenerationRequest $request, Generation $generation, SubmitGeneration $submit): RedirectResponse
    {
        abort_unless($request->user()->can('retry', $generation), 404);
        $generation->load('latestBackgroundJob');
        abort_unless($generation->isRetryEligible(), 404);

        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string} $input */
        $input = $request->validated();

        if ($input['submission_uuid'] === $generation->submission_uuid) {
            throw ValidationException::withMessages([
                'submission_uuid' => __('Use a fresh idempotency UUID for this retry confirmation.'),
            ]);
        }

        $retry = $submit->handle(
            $request->user(),
            GenerationInput::fromArray($input),
            $input['submission_uuid'],
            $generation,
        );

        return redirect()->route('generations.show', $retry);
    }

    public function create(Request $request, Generation $generation): Response
    {
        abort_unless($request->user()->can('retry', $generation), 404);
        $generation->load('latestBackgroundJob');
        abort_unless($generation->isRetryEligible(), 404);

        return Inertia::render('Generate', [
            'sizes' => array_map(fn (GenerationSize $size): string => $size->value, GenerationSize::cases()),
            'qualities' => array_map(fn (GenerationQuality $quality): string => $quality->value, GenerationQuality::cases()),
            'maximumReferenceImages' => 4,
            'retryOf' => [
                'uuid' => $generation->uuid,
                'prompt' => $generation->prompt,
                'size' => $generation->size->value,
                'quality' => $generation->quality->value,
                'reference_images' => $generation->reference_images,
            ],
        ]);
    }
}
