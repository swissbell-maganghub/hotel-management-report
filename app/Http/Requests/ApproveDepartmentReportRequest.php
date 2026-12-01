<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Keputusan akhir GM atas laporan yang sudah disetujui HOD. */
class ApproveDepartmentReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('report');

        return $report && $this->user()?->can('approve', $report);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:approved,returned'],
            'note' => ['required_if:decision,returned', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'note.required_if' => session('locale', 'id') === 'en'
                ? 'A note for the staff is required when rejecting a report.'
                : 'Catatan untuk staf wajib diisi saat menolak laporan.',
        ];
    }
}
