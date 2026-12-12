<?php

namespace App\Services;

use App\Models\Setting;

class SettingsService
{
    public function get(string $key, ?string $default = null): ?string
    {
        $value = Setting::find($key)?->value;

        return $value !== null && $value !== '' ? $value : $default;
    }

    /** @return array<string, ?string> */
    public function many(array $keys): array
    {
        $found = Setting::whereIn('key', $keys)->pluck('value', 'key')->all();

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $found[$key] ?? null;
        }

        return $out;
    }

    public function set(string $key, ?string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** بيانات المعرض المستخدمة في الفواتير والتقارير. */
    public function showroom(): array
    {
        $s = $this->many([
            'showroom.name', 'showroom.address', 'showroom.phone', 'showroom.email',
            'showroom.tax_number', 'showroom.logo', 'showroom.invoice_note',
        ]);

        $s['showroom.name'] = $s['showroom.name'] ?: config('app.name');

        return $s;
    }
}
