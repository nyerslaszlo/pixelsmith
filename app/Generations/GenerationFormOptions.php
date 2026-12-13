<?php

namespace App\Generations;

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
            'maximumReferenceImages' => 4,
        ];
    }
}
