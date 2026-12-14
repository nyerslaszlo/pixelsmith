<?php

namespace App\Http\Requests;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class GenerationInputRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string|Enum>>
     */
    public function rules(): array
    {
        $maximumReferenceImages = (int) config('pixelforge.limits.reference_images_per_generation');

        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::enum(GenerationSize::class)],
            'quality' => ['required', Rule::enum(GenerationQuality::class)],
            'reference_images' => ['sometimes', 'array', 'max:'.$maximumReferenceImages],
            'reference_images.*' => ['url:http,https'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $maximumReferenceImages = (int) config('pixelforge.limits.reference_images_per_generation');
        $messages = [
            'reference_images.max' => __('You can add up to :count reference images.', ['count' => $maximumReferenceImages]),
        ];

        foreach (range(0, $maximumReferenceImages - 1) as $index) {
            $number = $index + 1;
            $messages["reference_images.{$index}.url"] = __('Reference image :number must be a valid URL starting with http:// or https://.', ['number' => $number]);
        }

        return $messages;
    }
}
