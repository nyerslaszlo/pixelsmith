<?php

namespace App\Pixelforge;

use App\Models\Generation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    public const METADATA_GENERATION_UUID = 'pixelsmith_generation_uuid';

    public function createGeneration(Generation $generation): Response
    {
        return $this->request()
            ->withHeaders(['Idempotency-Key' => $generation->submission_uuid])
            ->post('/generations', [
                'prompt' => $generation->prompt,
                'size' => $generation->size->value,
                'quality' => $generation->quality->value,
                'reference_images' => $generation->reference_images,
                'metadata' => [
                    self::METADATA_GENERATION_UUID => $generation->uuid,
                ],
            ]);
    }

    public function retrieveGeneration(string $providerId): Response
    {
        return $this->request()->get('/generations/'.rawurlencode($providerId));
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
