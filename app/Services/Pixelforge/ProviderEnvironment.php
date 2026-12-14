<?php

namespace App\Services\Pixelforge;

final class ProviderEnvironment
{
    public static function fingerprint(): string
    {
        $baseUrl = rtrim((string) config('pixelforge.base_url'), '/');
        $apiKey = (string) config('pixelforge.api_key');

        return hash('sha256', $baseUrl."\n".$apiKey);
    }
}
