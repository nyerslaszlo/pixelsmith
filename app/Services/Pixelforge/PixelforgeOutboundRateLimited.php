<?php

namespace App\Services\Pixelforge;

use RuntimeException;

final class PixelforgeOutboundRateLimited extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('The shared Pixelforge request limit has been reached.');
    }
}
