<?php

namespace App\Http\Requests;

/**
 * Angka yang dipasang di Executive Dashboard: bentuk `metrics` sama dengan Jelajah Data, boleh kosong.
 */
class UpdateExecutiveFiguresRequest extends ReportExploreRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageExecutiveFigures();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'metrics' => ['present', 'array', 'max:12'],
            'metrics.*' => parent::rules()['metrics.*'],
        ];
    }
}
