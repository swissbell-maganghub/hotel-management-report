<?php

namespace App\Http\Requests;

use App\Enums\PowerProReportType;
use Illuminate\Foundation\Http\FormRequest;

class ReportExploreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canViewExecutiveDashboard();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $types = implode('|', array_column(PowerProReportType::cases(), 'value'));

        return [
            'metrics' => ['required', 'array', 'min:1', 'max:12'],
            'metrics.*' => ['required', 'string', 'distinct', 'max:140', "regex:/^({$types}):[a-z0-9_]+$/"],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$this->date('from')?->addYear()->toDateString()],
        ];
    }

    /**
     * @return list<array{type: PowerProReportType, key: string}>
     */
    public function metrics(): array
    {
        return array_map(function (string $id): array {
            [$type, $key] = explode(':', $id, 2);

            return ['type' => PowerProReportType::from($type), 'key' => $key];
        }, array_values($this->validated('metrics')));
    }
}
