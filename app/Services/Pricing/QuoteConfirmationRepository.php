<?php

namespace App\Services\Pricing;

use App\Models\QuoteConfirmation;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuoteConfirmationRepository
{
    public function issue(User $user, GenerationInput $input, GenerationQuote $quote): QuoteConfirmation
    {
        return QuoteConfirmation::create([
            'token' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'input_hash' => QuoteConfirmation::inputHash($input),
            'quote' => $quote->toArray(),
            'expires_at' => now()->addSeconds((int) config('pixelforge.quote_ttl_seconds')),
        ]);
    }

    public function confirm(User $user, GenerationInput $input, string $token): GenerationQuote
    {
        $confirmation = QuoteConfirmation::query()
            ->whereBelongsTo($user)
            ->where('token', $token)
            ->first();

        if ($confirmation === null
            || $confirmation->expires_at->lessThanOrEqualTo(now())
            || ! hash_equals($confirmation->input_hash, QuoteConfirmation::inputHash($input))) {
            throw ValidationException::withMessages([
                'quote_token' => __('This quote is missing, expired, or does not match the request. Review a fresh quote before submitting.'),
            ]);
        }

        return GenerationQuote::fromArray($confirmation->quote);
    }
}
