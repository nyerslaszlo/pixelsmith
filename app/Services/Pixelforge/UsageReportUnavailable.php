<?php

namespace App\Services\Pixelforge;

use RuntimeException;

final class UsageReportUnavailable extends RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(
            __('Pixelforge usage is unavailable, so reconciliation could not be refreshed. Local financial figures are unchanged.'),
            previous: $previous,
        );
    }
}
