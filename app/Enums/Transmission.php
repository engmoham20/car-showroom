<?php

namespace App\Enums;

enum Transmission: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
    case Cvt = 'cvt';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => 'أوتوماتيك',
            self::Manual => 'يدوي',
            self::Cvt => 'CVT',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $o = [];
        foreach (self::cases() as $c) {
            $o[$c->value] = $c->label();
        }

        return $o;
    }
}
