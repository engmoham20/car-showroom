<?php

namespace App\Support;

/**
 * التعامل مع المبالغ كأعداد صحيحة (أصغر وحدة = 0.01) لتجنب أخطاء الفاصلة العائمة.
 */
final class Money
{
    public static function toMinor(string|int|float|null $value): int
    {
        return (int) round(((float) ($value ?? 0)) * 100);
    }

    public static function fromMinor(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    public static function fmt(string|int|float|null $value): string
    {
        return number_format((float) ($value ?? 0), 2);
    }
}
