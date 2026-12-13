<?php

namespace App\Http\Requests;

class StoreGenerationRequest extends GenerationInputRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'submission_uuid' => ['required', 'uuid'],
            'quote_token' => ['required', 'uuid'],
        ];
    }
}
