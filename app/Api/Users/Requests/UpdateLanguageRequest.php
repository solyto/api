<?php

namespace App\Api\Users\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLanguageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'language' => ['required', 'string', Rule::in(config('app.locales'))],
        ];
    }
}
