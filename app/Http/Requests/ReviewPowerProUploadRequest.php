<?php

namespace App\Http\Requests;

use App\Models\ReportUpload;
use Illuminate\Foundation\Http\FormRequest;

class ReviewPowerProUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ReportUpload|null $upload */
        $upload = $this->route('upload');

        return $upload !== null && ($this->user()?->can('review', $upload) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $requireNote = $this->routeIs('powerpro.uploads.request_revision');

        return [
            'note' => [$requireNote ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $isEn = session('locale', 'id') === 'en';

        return [
            'note.required' => $isEn
                ? 'A revision note is required when requesting a revision.'
                : 'Catatan revisi wajib diisi saat meminta revisi.',
        ];
    }
}
