<?php

namespace App\Services\Pricing;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;

readonly class GenerationInput
{
    /**
     * @param  list<string>  $referenceImages
     */
    public function __construct(
        public string $prompt,
        public GenerationSize $size,
        public GenerationQuality $quality,
        public array $referenceImages = [],
    ) {}

    /**
     * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>}  $input
     */
    public static function fromArray(array $input): self
    {
        return new self(
            $input['prompt'],
            GenerationSize::from($input['size']),
            GenerationQuality::from($input['quality']),
            $input['reference_images'] ?? [],
        );
    }

    /**
     * @return array{prompt: string, size: string, quality: string, reference_images: list<string>}
     */
    public function toArray(): array
    {
        return [
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->referenceImages,
        ];
    }
}
