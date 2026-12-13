<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerationInputRequest;
use App\Models\ApplicationSetting;
use App\Pixelforge\PricingRepository;
use App\Pricing\GenerationInput;
use App\Pricing\GenerationPricingCalculator;
use App\Pricing\PricingUnavailable;
use Illuminate\Http\JsonResponse;

class GenerationQuoteController extends Controller
{
    public function __invoke(
        GenerationInputRequest $request,
        PricingRepository $pricing,
        GenerationPricingCalculator $calculator,
    ): JsonResponse {
        try {
            $schedule = $pricing->current();
        } catch (PricingUnavailable) {
            return response()->json([
                'message' => __('Pricing is temporarily unavailable. Try again.'),
            ], 503)->header('Retry-After', '5');
        }

        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>} $input */
        $input = $request->validated();
        $quote = $calculator->quote(
            GenerationInput::fromArray($input),
            $schedule,
            ApplicationSetting::current()->markup_percentage,
        );

        return response()->json($quote->toArray());
    }
}
