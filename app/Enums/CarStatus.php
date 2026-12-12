<?php

namespace App\Enums;

enum CarStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Rented = 'rented';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'متاحة',
            self::Reserved => 'محجوزة',
            self::Sold => 'مباعة',
            self::Rented => 'مؤجرة',
            self::Maintenance => 'تحت الصيانة',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Available => 'bg-green-100 text-green-700',
            self::Reserved => 'bg-amber-100 text-amber-700',
            self::Sold => 'bg-slate-200 text-slate-700',
            self::Rented => 'bg-blue-100 text-blue-700',
            self::Maintenance => 'bg-red-100 text-red-700',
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
