<?php

namespace App\Services\Generations;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;

class GenerationFormOptions
{
    /** @return array{sizes: list<string>, qualities: list<string>, maximumReferenceImages: int} */
    public function toArray(): array
    {
        return [
            'sizes' => array_map(fn (GenerationSize $size): string => $size->value, GenerationSize::cases()),
            'qualities' => array_map(fn (GenerationQuality $quality): string => $quality->value, GenerationQuality::cases()),
            'maximumReferenceImages' => (int) config('pixelforge.limits.reference_images_per_generation'),
        ];
    }
}
