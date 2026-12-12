<?php

namespace App\Reports;

use Carbon\Carbon;

/** مرشحات التقرير بعد تطبيعها (الفترة محسوبة من النطاق السريع أو التواريخ المخصصة). */
class FilterSet
{
    public const RANGES = [
        'today' => 'اليوم', 'yesterday' => 'أمس', 'this_week' => 'هذا الأسبوع', 'this_month' => 'هذا الشهر',
        'last_month' => 'الشهر الماضي', 'this_year' => 'هذه السنة', 'last_year' => 'السنة الماضية',
        'all' => 'كل الفترات', 'custom' => 'فترة مخصصة',
    ];

    public function __construct(
        public array $values,
        public ?Carbon $from,
        public ?Carbon $to,
        public Carbon $asOf,
        public string $rangeLabel,
    ) {
    }

    public static function make(array $input, array $defaults = []): self
    {
        $values = array_merge($defaults, array_filter($input, fn ($v) => $v !== null && $v !== ''));

        $range = $values['range'] ?? 'this_month';
        if (! isset(self::RANGES[$range])) {
            $range = 'this_month';
        }
        $values['range'] = $range;

        $now = now();
        [$from, $to] = match ($range) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'this_week' => [$now->copy()->startOfWeek(Carbon::SATURDAY), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'last_year' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            'custom' => [self::parse($values['from'] ?? null)?->startOfDay(), self::parse($values['to'] ?? null)?->endOfDay()],
            default => [null, null],
        };

        $asOf = self::parse($values['as_of'] ?? null) ?? $now->copy();

        $label = self::RANGES[$range];
        if ($from || $to) {
            $label .= ' ('.($from ? $from->format('Y-m-d') : '...').' → '.($to ? $to->format('Y-m-d') : '...').')';
        }

        return new self($values, $from, $to, $asOf->endOfDay(), $label);
    }

    private static function parse(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]) && $this->values[$key] !== '';
    }

    public function fromDate(): ?string
    {
        return $this->from?->toDateString();
    }

    public function toDate(): ?string
    {
        return $this->to?->toDateString();
    }
}
