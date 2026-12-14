<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMarkupRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'markup_percentage' => ['required', 'string', 'decimal:0,2', 'gte:0', 'lte:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'markup_percentage.decimal' => __('Use no more than two decimal places for the markup percentage.'),
        ];
    }
}
