<?php

namespace App\Enums;

enum FuelType: string
{
    case Petrol = 'petrol';
    case Diesel = 'diesel';
    case Hybrid = 'hybrid';
    case Electric = 'electric';
    case Gas = 'gas';

    public function label(): string
    {
        return match ($this) {
            self::Petrol => 'بنزين',
            self::Diesel => 'ديزل',
            self::Hybrid => 'هجين',
            self::Electric => 'كهرباء',
            self::Gas => 'غاز',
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
