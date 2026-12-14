<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\Response;

final readonly class SubmissionFailure
{
    private const TRANSIENT_CODES = [
        'network_outcome_unknown',
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
    ];

    private const PROVIDER_CODES = [
        'invalid_api_key',
        'validation_failed',
        'content_policy_violation',
        'not_found',
        'idempotency_key_reused',
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'daily_limit_exceeded',
        'overloaded',
        'date_range_too_long',
    ];

    private function __construct(
        public string $code,
        public string $technicalMessage,
        public bool $ambiguous,
        public ?int $retryAfter = null,
    ) {}

    public static function network(): self
    {
        return new self(
            'network_outcome_unknown',
            'The HTTP connection ended before a provider response was received; the submission outcome is unknown.',
            true,
        );
    }

    public static function fromResponse(Response $response): self
    {
        $providerCode = $response->json('error.code');
        $code = is_string($providerCode) && in_array($providerCode, self::PROVIDER_CODES, true)
            ? $providerCode
            : 'unexpected_provider_response';
        $retryAfter = $response->header('Retry-After');

        return new self(
            $code,
            $code === 'unexpected_provider_response'
                ? "Pixelforge returned an unrecognised HTTP {$response->status()} submission error."
                : "Pixelforge rejected the submission with HTTP {$response->status()} and provider code {$code}.",
            false,
            is_numeric($retryAfter) ? max(0, (int) $retryAfter) : null,
        );
    }

    public function isTransient(): bool
    {
        return in_array($this->code, self::TRANSIENT_CODES, true);
    }
}
