<?php

namespace App\Models;

use App\Enums\BackgroundJobStatus;
use App\Enums\BackgroundJobType;
use Database\Factories\BackgroundJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $generation_id
 * @property int $user_id
 * @property BackgroundJobType $type
 * @property BackgroundJobStatus $status
 * @property string|null $queue_uuid
 * @property int $attempts
 * @property string|null $progress
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property Carbon $queued_at
 * @property Carbon|null $available_at
 * @property Carbon|null $started_at
 * @property Carbon|null $last_attempt_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $failed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Generation $generation
 * @property-read User $user
 */
#[Fillable([
    'generation_id', 'user_id', 'type', 'status', 'queue_uuid', 'attempts',
    'progress', 'failure_code', 'failure_message', 'queued_at', 'available_at',
    'started_at', 'last_attempt_at', 'finished_at', 'failed_at',
])]
class BackgroundJob extends Model
{
    /** @use HasFactory<BackgroundJobFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => BackgroundJobStatus::Pending->value,
        'attempts' => 0,
    ];

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => BackgroundJobType::class,
            'status' => BackgroundJobStatus::class,
            'queued_at' => 'datetime',
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'finished_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
