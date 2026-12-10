<?php

namespace App\Enums;

enum PowerProReportType: string
{
    case Drr = 'DRR';
    case Rs = 'RS';

    public function departmentCode(): string
    {
        return (string) config("powerpro.report_types.{$this->value}.department_code", match ($this) {
            self::Drr => 'FIN',
            self::Rs => 'FO',
        });
    }

    public function label(string $locale = 'id'): string
    {
        $key = $locale === 'en' ? 'label_en' : 'label_id';

        return (string) config("powerpro.report_types.{$this->value}.{$key}", match ($this) {
            self::Drr => 'Daily Revenue Report (DRR)',
            self::Rs => 'Room Statistic Report (RS)',
        });
    }

    /**
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        /** @var list<string> $extensions */
        $extensions = config("powerpro.report_types.{$this->value}.extensions", ['xls']);

        return $extensions;
    }

    /**
     * @return list<self>
     */
    public static function forDepartmentCode(string $departmentCode): array
    {
        $normalized = strtoupper(trim($departmentCode));

        return array_values(array_filter(
            self::cases(),
            fn (self $type): bool => strtoupper($type->departmentCode()) === $normalized
        ));
    }
}
