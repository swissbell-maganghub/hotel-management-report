<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommitPowerProUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return count($this->user()?->uploadablePowerProReportTypes() ?? []) > 0;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'preview_token' => ['required', 'string', 'max:80'],
            'intent' => ['required', Rule::in(['draft', 'submit'])],
            'selected_indices' => ['nullable', 'array'],
            'selected_indices.*' => ['integer', 'min:0'],
        ];
    }
}
