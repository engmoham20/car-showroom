<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>عقد تأجير {{ $contract->contract_number }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-surface p-6 font-sans text-slate-800">
    <div class="mx-auto max-w-3xl rounded-xl border border-slate-300 bg-white p-8 text-sm">
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div class="flex items-center gap-3">
                @if ($showroom['showroom.logo'])
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($showroom['showroom.logo']) }}" alt="" class="h-16 w-16 object-contain">
                @endif
                <div>
                    <h1 class="text-xl font-bold">{{ $showroom['showroom.name'] }}</h1>
                    <div class="text-xs text-slate-500">{{ $showroom['showroom.address'] }}</div>
                    <div class="text-xs text-slate-500" dir="ltr">{{ $showroom['showroom.phone'] }}</div>
                </div>
            </div>
            <div class="text-end">
                <h2 class="text-lg font-bold">عقد تأجير سيارة</h2>
                <div dir="ltr">{{ $contract->contract_number }}</div>
                <div class="text-slate-500">{{ $contract->created_at->format('Y-m-d') }}</div>
                @if ($contract->status === 'cancelled') <div class="font-bold text-red-600">ملغى</div> @endif
            </div>
        </div>

        <div class="grid gap-6 py-5 sm:grid-cols-2">
            <div>
                <h3 class="mb-1 font-semibold">المستأجر (الطرف الثاني)</h3>
                <div>{{ $contract->renter_name }}</div>
                <div dir="ltr" class="text-start">{{ $contract->renter_phone }}</div>
                @if ($contract->renter_id_number) <div>الهوية: <span dir="ltr">{{ $contract->renter_id_number }}</span></div> @endif
                @if ($contract->license_number) <div>رخصة القيادة: <span dir="ltr">{{ $contract->license_number }}</span></div> @endif
                @if ($contract->renter_address) <div>{{ $contract->renter_address }}</div> @endif
            </div>
            <div>
                <h3 class="mb-1 font-semibold">السيارة</h3>
                <div>{{ $contract->car->displayName() }}</div>
                <div>اللون: {{ $contract->car->color ?? '—' }}</div>
                <div dir="ltr" class="text-start">VIN: {{ $contract->car->vin ?? '—' }}</div>
                <div dir="ltr" class="text-start">اللوحة: {{ $contract->car->plate_number ?? '—' }}</div>
                <div>بدون سائق</div>
            </div>
        </div>

        <table class="w-full">
            <tbody>
                <tr class="border-y border-slate-200"><td class="py-2">من</td><td class="py-2 text-end">{{ $contract->start_at->format('Y-m-d H:i') }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">إلى (التسليم المتوقع)</td><td class="py-2 text-end">{{ $contract->end_at->format('Y-m-d H:i') }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">المدة</td><td class="py-2 text-end">{{ $contract->days }} يوم</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">قيمة الإيجار</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->subtotal) }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">الخصم</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->discount) }}</td></tr>
                <tr class="border-b border-slate-200 font-bold"><td class="py-2">إجمالي الإيجار</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->total_amount) }}</td></tr>
                @if ($contract->charges_total > 0)
                    <tr class="border-b border-slate-200"><td class="py-2">رسوم إضافية</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->charges_total) }}</td></tr>
                @endif
                <tr class="border-b border-slate-200"><td class="py-2">المدفوع</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->paid_amount) }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">التأمين المالي (مسترد)</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($contract->deposit_amount) }}</td></tr>
            </tbody>
        </table>

        @foreach ($contract->inspections as $in)
            <div class="mt-4 rounded-lg border border-slate-200 p-3">
                <div class="font-semibold">{{ $in->type === 'pickup' ? 'فحص التسليم' : 'فحص الاستلام' }} — {{ $in->inspected_at->format('Y-m-d H:i') }}</div>
                <div>العداد: <span dir="ltr">{{ number_format($in->odometer) }}</span> كم · الوقود: {{ $fuels[$in->fuel_level] ?? $in->fuel_level }}</div>
                @if ($in->condition_notes) <div>الحالة: {{ $in->condition_notes }}</div> @endif
                @if ($in->damages) <div>الأضرار: {{ $in->damages }}</div> @endif
            </div>
        @endforeach

        @if ($contract->terms)
            <h3 class="mb-1 mt-5 font-semibold">الشروط والأحكام</h3>
            <p class="whitespace-pre-line text-xs leading-6">{{ $contract->terms }}</p>
        @endif

        <div class="mt-3 text-slate-500">الموظف المسؤول: {{ $contract->employee?->name }}</div>

        <div class="mt-12 grid grid-cols-2 gap-8 text-center">
            <div class="border-t border-slate-400 pt-2">توقيع المستأجر</div>
            <div class="border-t border-slate-400 pt-2">توقيع وختم المعرض</div>
        </div>

        <div class="no-print mt-8 text-center">
            <button type="button" onclick="window.print()" class="btn-primary">طباعة / حفظ PDF</button>
        </div>
    </div>
</body>
</html>
