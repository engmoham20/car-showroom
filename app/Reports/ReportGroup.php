<?php

namespace App\Reports;

use App\Models\User;
use App\Support\Money;

abstract class ReportGroup
{
    /** @return array<string, array> تعريفات التقارير */
    abstract public function definitions(): array;

    public function run(string $key, FilterSet $filters, User $user): ReportResult
    {
        $method = $this->definitions()[$key]['handler'];

        return $this->{$method}($filters, $user, $key);
    }

    protected function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    /** نص عشري/مبلغ → رقم. */
    protected function num(mixed $value): float
    {
        return Money::toMinor($value) / 100;
    }

    protected function minor(mixed $value): int
    {
        return Money::toMinor($value);
    }

    protected function date(mixed $value, string $format = 'Y-m-d'): string
    {
        return $value ? $value->format($format) : '';
    }

    protected function bucket(mixed $date, string $groupBy): string
    {
        return $groupBy === 'month' ? $date->format('Y-m') : $date->format('Y-m-d');
    }

    protected function chartFrom(array $rows, string $labelKey, array $series): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => ! isset($r['_row'])));
        $rows = array_slice($rows, 0, 40);

        return [
            'labels' => array_map(fn ($r) => (string) $r[$labelKey], $rows),
            'series' => array_map(fn ($s) => [
                'name' => $s['name'],
                'values' => array_map(fn ($r) => (float) $r[$s['key']], $rows),
            ], $series),
        ];
    }

    protected function totalsFor(array $rows, array $keys, string $labelKey, string $label = 'الإجمالي'): array
    {
        $plain = array_filter($rows, fn ($r) => ! isset($r['_row']));
        $totals = [$labelKey => $label];
        foreach ($keys as $key) {
            $totals[$key] = round(array_sum(array_map(fn ($r) => (float) ($r[$key] ?? 0), $plain)), 2);
        }

        return $totals;
    }

    protected function statusLabel(string $value, array $map): string
    {
        return $map[$value] ?? $value;
    }
}
