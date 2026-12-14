<?php

namespace App\Services\Pixelforge;

use App\Models\Generation;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class PixelforgeClient
{
    public const METADATA_GENERATION_UUID = 'pixelsmith_generation_uuid';

    public function createGeneration(Generation $generation): Response
    {
        return $this->send(fn (PendingRequest $request): Response => $request
            ->withHeaders(['Idempotency-Key' => $generation->submission_uuid])
            ->post('/generations', [
                'prompt' => $generation->prompt,
                'size' => $generation->size->value,
                'quality' => $generation->quality->value,
                'reference_images' => $generation->reference_images,
                'metadata' => [
                    self::METADATA_GENERATION_UUID => $generation->uuid,
                ],
            ]));
    }

    public function retrieveGeneration(string $providerId): Response
    {
        return $this->send(fn (PendingRequest $request): Response => $request
            ->get('/generations/'.rawurlencode($providerId)));
    }

    public function usage(string $startDate, string $endDate): Response
    {
        return $this->send(fn (PendingRequest $request): Response => $request
            ->get('/usage', [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]));
    }

    /** @param Closure(PendingRequest): Response $operation */
    private function send(Closure $operation): Response
    {
        $key = 'pixelforge:authenticated';
        $response = RateLimiter::attempt(
            $key,
            (int) config('pixelforge.limits.authenticated_requests_per_minute'),
            fn (): Response => $operation($this->request()),
            60,
        );

        if (! $response instanceof Response) {
            throw new PixelforgeOutboundRateLimited(RateLimiter::availableIn($key));
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl((string) config('pixelforge.base_url'))
            ->acceptJson()
            ->asJson()
            ->withToken((string) config('pixelforge.api_key'))
            ->connectTimeout((int) config('pixelforge.http.connect_timeout'))
            ->timeout((int) config('pixelforge.http.timeout'));
    }
}
