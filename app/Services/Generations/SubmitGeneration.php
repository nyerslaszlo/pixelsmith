<?php

namespace App\Services\Generations;

use App\Services\Credits\CreditBalanceService;
use App\Enums\BackgroundJobType;
use App\Events\GenerationUpdatedEvent;
use App\Jobs\SubmitGenerationJob;
use App\Models\ApplicationSetting;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\ProviderEnvironment;
use App\Services\Pricing\GenerationInput;
use App\Services\Pricing\GenerationQuote;
use App\Services\Pricing\QuoteConfirmationRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitGeneration
{
    public function __construct(
        private QuoteConfirmationRepository $quotes,
        private CreditBalanceService $creditBalances,
    ) {}

    public function submit(User $user, GenerationInput $input, string $submissionUuid, string $quoteToken, ?Generation $retryOf = null): Generation
    {
        $existing = $this->existing($user, $submissionUuid);

        if ($existing !== null) {
            return $existing;
        }

        $this->ensureWithinSubmissionRate($user);

        $quote = $this->quotes->confirm($user, $input, $quoteToken);

        return DB::transaction(function () use ($user, $input, $submissionUuid, $quote, $retryOf): Generation {
            ApplicationSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $existing = $this->existing($user, $submissionUuid, lock: true);

            if ($existing !== null) {
                return $existing;
            }

            $this->ensureWithinGenerationLimits($user);

            $generation = $this->create($user, $input, $submissionUuid, $quote, $retryOf);
            $this->creditBalances->reserve($user, $generation, $generation->maximum_user_charge);
            $backgroundJob = $generation->backgroundJobs()->create([
                'user_id' => $user->id,
                'type' => BackgroundJobType::Submission,
                'queued_at' => now(),
            ]);

            DB::afterCommit(function () use ($backgroundJob, $generation): void {
                SubmitGenerationJob::dispatch($backgroundJob->id);
                GenerationUpdatedEvent::dispatch($generation);
            });

            return $generation;
        });
    }

    private function ensureWithinSubmissionRate(User $user): void
    {
        $userKey = 'generation-submission:user:'.$user->id;
        $applicationKey = 'generation-submission:application';
        $userMaximum = (int) config('pixelforge.limits.submissions_per_user_per_minute');
        $applicationMaximum = (int) config('pixelforge.limits.submissions_per_application_per_minute');

        if (RateLimiter::tooManyAttempts($userKey, $userMaximum)) {
            throw ValidationException::withMessages(['submission' => __('You have submitted too many generations. Try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($userKey),
            ])]);
        }

        if (RateLimiter::tooManyAttempts($applicationKey, $applicationMaximum)) {
            throw ValidationException::withMessages(['submission' => __('The application is receiving too many generation requests. Try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($applicationKey),
            ])]);
        }

        RateLimiter::hit($userKey, 60);
        RateLimiter::hit($applicationKey, 60);
    }

    private function ensureWithinGenerationLimits(User $user): void
    {
        $activeMaximum = (int) config('pixelforge.limits.active_per_user');

        if (Generation::query()->whereBelongsTo($user)->active()->count() >= $activeMaximum) {
            throw ValidationException::withMessages(['submission' => __('You already have :count active generations. Wait for one to finish before submitting another.', [
                'count' => $activeMaximum,
            ])]);
        }

        $startOfDay = now()->utc()->startOfDay();
        $endOfDay = $startOfDay->copy()->addDay();
        $acceptedToday = fn () => Generation::query()
            ->where('accepted_at', '>=', $startOfDay)
            ->where('accepted_at', '<', $endOfDay);
        $userDailyMaximum = (int) config('pixelforge.limits.accepted_per_user_per_day');

        if ($acceptedToday()->whereBelongsTo($user)->count() >= $userDailyMaximum) {
            throw ValidationException::withMessages([
                'submission' => __('You have reached your daily generation limit. Try again after midnight UTC.'),
            ]);
        }

        $applicationDailyMaximum = (int) config('pixelforge.limits.accepted_per_application_per_day');

        if ($acceptedToday()->count() >= $applicationDailyMaximum) {
            throw ValidationException::withMessages([
                'submission' => __('The application has reached its daily generation limit. Try again after midnight UTC.'),
            ]);
        }
    }

    private function existing(User $user, string $submissionUuid, bool $lock = false): ?Generation
    {
        return Generation::query()
            ->whereBelongsTo($user)
            ->where('submission_uuid', $submissionUuid)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function create(User $user, GenerationInput $input, string $submissionUuid, GenerationQuote $quote, ?Generation $retryOf): Generation
    {
        return Generation::create([
            'uuid' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'retry_of_generation_id' => $retryOf?->id,
            'submission_uuid' => $submissionUuid,
            'provider_fingerprint' => ProviderEnvironment::fingerprint(),
            'prompt' => $input->prompt,
            'size' => $input->size,
            'quality' => $input->quality,
            'reference_images' => $input->referenceImages,
            'quote_rates' => $quote->rates->toArray(),
            'markup_percentage' => $quote->markupPercentage,
            'minimum_tokens' => $quote->minimum->tokens->toArray(),
            'nominal_tokens' => $quote->nominal->tokens->toArray(),
            'maximum_tokens' => $quote->maximum->tokens->toArray(),
            'minimum_provider_cost' => (string) $quote->minimum->providerCost->getAmount(),
            'nominal_provider_cost' => (string) $quote->nominal->providerCost->getAmount(),
            'maximum_provider_cost' => (string) $quote->maximum->providerCost->getAmount(),
            'minimum_user_charge' => (string) $quote->minimum->userCharge->getAmount(),
            'nominal_user_charge' => (string) $quote->nominal->userCharge->getAmount(),
            'maximum_user_charge' => (string) $quote->maximum->userCharge->getAmount(),
        ]);
    }
}
