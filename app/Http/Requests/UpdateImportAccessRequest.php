<?php

namespace App\Http\Requests;

use App\Enums\ReportImporter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateImportAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageImportAccess();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'importer' => ['required', Rule::enum(ReportImporter::class)],
            'requires_approval' => ['required', 'boolean'],
        ];
    }
}
