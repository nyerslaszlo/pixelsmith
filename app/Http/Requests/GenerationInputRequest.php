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
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::enum(GenerationSize::class)],
            'quality' => ['required', Rule::enum(GenerationQuality::class)],
            'reference_images' => ['sometimes', 'array', 'max:4'],
            'reference_images.*' => ['url:http,https'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $messages = [
            'reference_images.max' => 'You can add up to four reference images.',
        ];

        foreach (range(0, 3) as $index) {
            $number = $index + 1;
            $messages["reference_images.{$index}.url"] = "Reference image {$number} must be a valid URL starting with http:// or https://.";
        }

        return $messages;
    }
}
