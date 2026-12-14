<?php

namespace App\Models;

use App\Casts\ProviderCostCast;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int|null $retry_of_generation_id
 * @property string $submission_uuid
 * @property string|null $provider_id
 * @property string|null $provider_fingerprint
 * @property string $prompt
 * @property GenerationSize $size
 * @property GenerationQuality $quality
 * @property list<string> $reference_images
 * @property GenerationStatus $status
 * @property bool $stalled
 * @property array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string} $quote_rates
 * @property array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}|null $locked_rates
 * @property string $markup_percentage
 * @property array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int} $minimum_tokens
 * @property array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int} $nominal_tokens
 * @property array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int} $maximum_tokens
 * @property string $minimum_provider_cost
 * @property string $nominal_provider_cost
 * @property string $maximum_provider_cost
 * @property string $minimum_user_charge
 * @property string $nominal_user_charge
 * @property string $maximum_user_charge
 * @property array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int, total_tokens?: int}|null $usage
 * @property string|null $actual_provider_cost
 * @property string|null $actual_user_charge
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property string|null $provider_error_code
 * @property Carbon|null $submitted_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $provider_created_at
 * @property Carbon|null $provider_started_at
 * @property Carbon|null $provider_completed_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $user
 * @property-read Generation|null $retryOf
 * @property-read Collection<int, BackgroundJob> $backgroundJobs
 * @property-read BackgroundJob|null $latestBackgroundJob
 * @property-read Collection<int, WebhookEvent> $webhookEvents
 * @property-read CreditReservation|null $creditReservation
 */
#[Fillable([
    'uuid', 'user_id', 'retry_of_generation_id', 'submission_uuid', 'provider_id', 'provider_fingerprint',
    'prompt', 'size', 'quality', 'reference_images', 'status', 'stalled',
    'quote_rates', 'locked_rates', 'markup_percentage', 'minimum_tokens',
    'nominal_tokens', 'maximum_tokens', 'minimum_provider_cost',
    'nominal_provider_cost', 'maximum_provider_cost', 'minimum_user_charge',
    'nominal_user_charge', 'maximum_user_charge', 'usage', 'actual_provider_cost',
    'actual_user_charge', 'image_url', 'image_url_expires_at', 'provider_error_code',
    'submitted_at', 'accepted_at', 'provider_created_at', 'provider_started_at',
    'provider_completed_at', 'completed_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => GenerationStatus::Queued->value,
        'stalled' => false,
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isRetryEligible(): bool
    {
        if ($this->status !== GenerationStatus::Failed || $this->stalled) {
            return false;
        }

        $code = $this->provider_error_code ?? $this->latestBackgroundJob?->failure_code;

        return $code === null || in_array($code, [
            'generation_failed',
            'internal_error',
            'rate_limit_exceeded',
            'concurrency_limit_exceeded',
            'daily_limit_exceeded',
            'overloaded',
            'unexpected_provider_response',
        ], true);
    }

    /**
     * @param  Builder<Generation>  $query
     * @return Builder<Generation>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function retryOf(): BelongsTo
    {
        return $this->belongsTo(Generation::class, 'retry_of_generation_id');
    }

    /** @return HasMany<BackgroundJob, $this> */
    public function backgroundJobs(): HasMany
    {
        return $this->hasMany(BackgroundJob::class);
    }

    /** @return HasOne<CreditReservation, $this> */
    public function creditReservation(): HasOne
    {
        return $this->hasOne(CreditReservation::class);
    }

    /** @return HasMany<WebhookEvent, $this> */
    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }

    /** @return HasOne<BackgroundJob, $this> */
    public function latestBackgroundJob(): HasOne
    {
        return $this->hasOne(BackgroundJob::class)->latestOfMany();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size' => GenerationSize::class,
            'quality' => GenerationQuality::class,
            'reference_images' => 'array',
            'status' => GenerationStatus::class,
            'stalled' => 'boolean',
            'quote_rates' => 'array',
            'locked_rates' => 'array',
            'markup_percentage' => 'decimal:2',
            'minimum_tokens' => 'array',
            'nominal_tokens' => 'array',
            'maximum_tokens' => 'array',
            'minimum_provider_cost' => ProviderCostCast::class,
            'nominal_provider_cost' => ProviderCostCast::class,
            'maximum_provider_cost' => ProviderCostCast::class,
            'minimum_user_charge' => 'decimal:9',
            'nominal_user_charge' => 'decimal:9',
            'maximum_user_charge' => 'decimal:9',
            'usage' => 'array',
            'actual_provider_cost' => ProviderCostCast::class,
            'actual_user_charge' => 'decimal:9',
            'image_url_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'accepted_at' => 'datetime',
            'provider_created_at' => 'datetime',
            'provider_started_at' => 'datetime',
            'provider_completed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
