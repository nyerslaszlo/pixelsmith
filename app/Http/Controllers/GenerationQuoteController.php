<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerationInputRequest;
use App\Models\ApplicationSetting;
use App\Services\Credits\CreditBalanceService;
use App\Services\Pixelforge\PricingRepository;
use App\Services\Pricing\GenerationInput;
use App\Services\Pricing\GenerationPricingCalculator;
use App\Services\Pricing\PricingUnavailable;
use App\Services\Pricing\QuoteConfirmationRepository;
use Illuminate\Http\JsonResponse;

class GenerationQuoteController extends Controller
{
    public function __invoke(
        GenerationInputRequest $request,
        PricingRepository $pricing,
        GenerationPricingCalculator $calculator,
        QuoteConfirmationRepository $confirmations,
        CreditBalanceService $creditBalances,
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
        $input = GenerationInput::fromArray($input);
        $quote = $calculator->quote(
            $input,
            $schedule,
            ApplicationSetting::current()->markup_percentage,
        );
        $confirmation = $confirmations->issue($request->user(), $input, $quote);
        $balance = $creditBalances->forUser($request->user());
        $requiredMaximum = (string) $quote->maximum->userCharge->getAmount();

        return response()->json([
            ...$quote->toArray(),
            'quote_token' => $confirmation->token,
            'available_credits' => $balance->available,
            'reserved_credits' => $balance->reserved,
            'required_maximum_credits' => $requiredMaximum,
            'affordable' => $creditBalances->affords($balance, $requiredMaximum),
        ]);
    }
}
