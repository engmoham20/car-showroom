<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>بطاقة السيارة {{ $car->internal_number }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-surface p-6 font-sans text-slate-800">
    <div class="mx-auto max-w-3xl rounded-xl border border-slate-300 bg-white p-8">
        <div class="mb-6 flex items-start justify-between border-b border-slate-200 pb-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $car->displayName() }}</h1>
                <p class="text-sm text-slate-500" dir="ltr">{{ $car->internal_number }}</p>
            </div>
            <div class="text-end text-sm text-slate-500">
                <div>تاريخ الطباعة: {{ now()->format('Y-m-d H:i') }}</div>
                <div>{{ auth()->user()->name }}</div>
            </div>
        </div>

        @if ($car->coverUrl())
            <img src="{{ $car->coverUrl() }}" alt="" class="mb-6 max-h-72 w-full rounded-lg object-cover">
        @endif

        <table class="w-full text-sm">
            @php
                $rows = [
                    'الماركة / الموديل' => $car->brand?->name.' '.$car->carModel?->name,
                    'سنة الصنع' => $car->year,
                    'اللون' => $car->color,
                    'رقم الهيكل' => $car->vin,
                    'رقم اللوحة' => $car->plate_number,
                    'نوع السيارة' => $car->body_type?->label(),
                    'المحرك' => trim(($car->engine_type ?? '').' '.($car->engine_capacity ?? '')),
                    'الوقود' => $car->fuel_type?->label(),
                    'ناقل الحركة' => $car->transmission?->label(),
                    'المسافة المقطوعة' => $car->mileage !== null ? number_format($car->mileage).' كم' : null,
                    'الحالة' => $car->condition?->label(),
                    'سعر البيع' => $car->is_for_sale ? \App\Support\Money::fmt($car->sale_price) : null,
                    'التأجير اليومي' => $car->is_for_rent ? \App\Support\Money::fmt($car->rent_daily) : null,
                ];
            @endphp
            @foreach ($rows as $label => $value)
                @if ($value !== null && $value !== '')
                    <tr class="border-b border-slate-100">
                        <td class="w-1/3 py-2 text-slate-500">{{ $label }}</td>
                        <td class="py-2 font-medium" dir="auto">{{ $value }}</td>
                    </tr>
                @endif
            @endforeach
        </table>

        @if ($car->description)
            <p class="mt-4 whitespace-pre-line text-sm">{{ $car->description }}</p>
        @endif

        <div class="no-print mt-8 text-center">
            <button type="button" onclick="window.print()" class="btn-primary">طباعة</button>
        </div>
    </div>
</body>
</html>
