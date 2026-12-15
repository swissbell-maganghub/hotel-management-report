<?php

namespace App\Http\Requests;

use App\Enums\PowerProReportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewPowerProUploadRequest extends FormRequest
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
            'files' => ['required', 'array', 'min:1', 'max:31'],
            'files.*' => ['required', 'file', 'max:10240'],
            'expected_type' => ['nullable', Rule::enum(PowerProReportType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $isEn = session('locale', 'id') === 'en';

        return [
            'files.required' => $isEn ? 'Please select at least one Power Pro file.' : 'Pilih minimal satu file Power Pro.',
            'files.max' => $isEn ? 'You can upload up to 31 files at once.' : 'Maksimal 31 file dalam satu kali unggah bulk.',
            'files.*.max' => $isEn ? 'Each file must be at most 10 MB.' : 'Ukuran setiap file maksimal 10 MB.',
        ];
    }
}
