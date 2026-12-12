<?php

namespace App\Reports;

class ReportFormatter
{
    public static function cell(mixed $value, string $type = 'text'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => number_format((float) $value, 2),
            'int' => number_format((float) $value),
            'percent' => number_format((float) $value, 1).'%',
            default => (string) $value,
        };
    }
}
