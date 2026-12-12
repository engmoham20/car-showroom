<?php

namespace App\Reports;

/**
 * نتيجة تقرير موحدة تُعرض في الشاشة وتُصدَّر PDF وExcel وتُطبع.
 *
 * columns: [['key'=>..., 'label'=>..., 'type'=>text|money|int|percent]]
 * rows:    صفوف مفتاحها مفاتيح الأعمدة، ويمكن إضافة '_row' => 'section'|'total' للتنسيق.
 * totals:  صف إجماليات بنفس المفاتيح.
 */
class ReportResult
{
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
        public array $totals = [],
        public array $summary = [],
        public ?array $chart = null,
        public array $notes = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }
}
