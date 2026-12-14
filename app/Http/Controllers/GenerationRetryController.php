<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Services\Credits\CreditBalanceService;
use App\Services\Generations\GenerationFormOptions;
use App\Services\Generations\SubmitGeneration;
use App\Services\Pricing\GenerationInput;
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

        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>, submission_uuid: string, quote_token: string} $input */
        $input = $request->validated();

        if ($input['submission_uuid'] === $generation->submission_uuid) {
            throw ValidationException::withMessages([
                'submission_uuid' => __('Use a fresh idempotency UUID for this retry confirmation.'),
            ]);
        }

        $retry = $submit->submit(
            $request->user(),
            GenerationInput::fromArray($input),
            $input['submission_uuid'],
            $input['quote_token'],
            $generation,
        );

        return redirect()->route('generations.show', $retry);
    }

    public function create(Request $request, Generation $generation, GenerationFormOptions $options, CreditBalanceService $creditBalances): Response
    {
        abort_unless($request->user()->can('retry', $generation), 404);
        $generation->load('latestBackgroundJob');
        abort_unless($generation->isRetryEligible(), 404);

        return Inertia::render('Generate', [
            ...$options->toArray(),
            'creditBalance' => $creditBalances->forUser($request->user())->toArray(),
            'creditPack' => $creditBalances->pack(),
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
