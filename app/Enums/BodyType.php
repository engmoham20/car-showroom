<?php

namespace App\Enums;

enum BodyType: string
{
    case Sedan = 'sedan';
    case Suv = 'suv';
    case Hatchback = 'hatchback';
    case Pickup = 'pickup';
    case Coupe = 'coupe';
    case Van = 'van';
    case Truck = 'truck';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Sedan => 'سيدان',
            self::Suv => 'دفع رباعي / SUV',
            self::Hatchback => 'هاتشباك',
            self::Pickup => 'بيك أب',
            self::Coupe => 'كوبيه',
            self::Van => 'فان / حافلة صغيرة',
            self::Truck => 'شاحنة',
            self::Other => 'أخرى',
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
