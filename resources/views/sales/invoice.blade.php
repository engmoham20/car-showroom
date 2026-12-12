<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>فاتورة {{ $sale->invoice_number }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-surface p-6 font-sans text-slate-800">
    <div class="mx-auto max-w-3xl rounded-xl border border-slate-300 bg-white p-8">
        <div class="flex items-start justify-between border-b border-slate-200 pb-4">
            <div class="flex items-center gap-3">
                @if ($showroom['showroom.logo'])
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($showroom['showroom.logo']) }}" alt="" class="h-16 w-16 object-contain">
                @endif
                <div>
                    <h1 class="text-xl font-bold">{{ $showroom['showroom.name'] }}</h1>
                    <div class="text-xs text-slate-500">{{ $showroom['showroom.address'] }}</div>
                    <div class="text-xs text-slate-500" dir="ltr">{{ $showroom['showroom.phone'] }} {{ $showroom['showroom.email'] ? '· '.$showroom['showroom.email'] : '' }}</div>
                    @if ($showroom['showroom.tax_number']) <div class="text-xs text-slate-500">الرقم الضريبي: {{ $showroom['showroom.tax_number'] }}</div> @endif
                </div>
            </div>
            <div class="text-end">
                <h2 class="text-lg font-bold">فاتورة بيع</h2>
                <div class="text-sm" dir="ltr">{{ $sale->invoice_number }}</div>
                <div class="text-sm text-slate-500">{{ $sale->sale_date->format('Y-m-d') }}</div>
                @if ($sale->status === 'cancelled') <div class="mt-1 font-bold text-red-600">ملغاة</div> @endif
            </div>
        </div>

        <div class="grid gap-6 py-5 text-sm sm:grid-cols-2">
            <div>
                <h3 class="mb-1 font-semibold">بيانات المشتري</h3>
                <div>{{ $sale->buyer_name }}</div>
                <div dir="ltr" class="text-start">{{ $sale->buyer_phone }}</div>
                @if ($sale->buyer_id_number) <div>الهوية: <span dir="ltr">{{ $sale->buyer_id_number }}</span></div> @endif
                @if ($sale->buyer_address) <div>{{ $sale->buyer_address }}</div> @endif
            </div>
            <div>
                <h3 class="mb-1 font-semibold">بيانات السيارة</h3>
                <div>{{ $sale->car->displayName() }}</div>
                <div>اللون: {{ $sale->car->color ?? '—' }}</div>
                <div dir="ltr" class="text-start">VIN: {{ $sale->car->vin ?? '—' }}</div>
                <div dir="ltr" class="text-start">اللوحة: {{ $sale->car->plate_number ?? '—' }}</div>
                <div>الرقم الداخلي: <span dir="ltr">{{ $sale->car->internal_number }}</span></div>
            </div>
        </div>

        <table class="w-full text-sm">
            <tbody>
                <tr class="border-y border-slate-200"><td class="py-2">السعر الأصلي</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($sale->list_price) }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">الخصم</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($sale->discount) }}</td></tr>
                <tr class="border-b border-slate-200 font-bold"><td class="py-2">الإجمالي النهائي</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($sale->final_amount) }}</td></tr>
                <tr class="border-b border-slate-200"><td class="py-2">المبلغ المدفوع</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($sale->paid_amount) }}</td></tr>
                <tr class="border-b border-slate-200 font-semibold"><td class="py-2">المتبقي</td><td class="py-2 text-end">{{ \App\Support\Money::fmt($sale->remainingMinor() / 100) }}</td></tr>
            </tbody>
        </table>

        @if ($sale->payments->isNotEmpty())
            <h3 class="mb-1 mt-5 text-sm font-semibold">الدفعات</h3>
            <table class="w-full text-xs">
                @foreach ($sale->payments as $p)
                    <tr class="border-b border-slate-100">
                        <td class="py-1">{{ $p->payment_date->format('Y-m-d') }}</td>
                        <td class="py-1">{{ $methods[$p->method] ?? $p->method }}</td>
                        <td class="py-1 text-end">{{ \App\Support\Money::fmt($p->amount) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        <div class="mt-6 text-sm text-slate-500">الموظف: {{ $sale->employee?->name }}</div>
        @if ($showroom['showroom.invoice_note']) <p class="mt-3 text-xs text-slate-500">{{ $showroom['showroom.invoice_note'] }}</p> @endif

        <div class="mt-12 grid grid-cols-2 gap-8 text-center text-sm">
            <div class="border-t border-slate-400 pt-2">توقيع المشتري</div>
            <div class="border-t border-slate-400 pt-2">توقيع وختم المعرض</div>
        </div>

        <div class="no-print mt-8 text-center">
            <button type="button" onclick="window.print()" class="btn-primary">طباعة / حفظ PDF</button>
        </div>
    </div>
</body>
</html>
