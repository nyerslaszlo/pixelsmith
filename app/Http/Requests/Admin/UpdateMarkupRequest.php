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
            'markup_percentage' => ['required', 'string', 'decimal:0,9', 'gte:0', 'lte:1000'],
        ];
    }
}
