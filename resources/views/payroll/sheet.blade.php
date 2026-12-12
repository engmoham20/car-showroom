<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مسير رواتب {{ $payroll->period }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-surface p-6 font-sans text-slate-800">
    <div class="mx-auto max-w-5xl rounded-xl border border-slate-300 bg-white p-8 text-sm">
        <div class="mb-4 flex items-start justify-between border-b border-slate-200 pb-3">
            <div><h1 class="text-xl font-bold">{{ $showroom['showroom.name'] }}</h1><div class="text-xs text-slate-500">{{ $showroom['showroom.address'] }}</div></div>
            <div class="text-end"><h2 class="text-lg font-bold">مسير رواتب شهر <span dir="ltr">{{ $payroll->period }}</span></h2>
                <div class="text-xs text-slate-500">{{ $payroll->status === 'approved' ? 'معتمد' : 'مسودة' }} · طُبع {{ now()->format('Y-m-d H:i') }} · {{ auth()->user()->name }}</div></div>
        </div>
        <table class="w-full text-xs">
            <thead><tr class="border-b border-slate-300 text-start"><th class="py-2 text-start">الموظف</th><th class="text-start">الأساسي</th><th class="text-start">البدلات</th><th class="text-start">المكافآت</th><th class="text-start">الخصومات</th><th class="text-start">السلف</th><th class="text-start">الصافي</th><th class="text-start">المصروف</th><th class="text-start">التوقيع</th></tr></thead>
            <tbody>
                @foreach ($payroll->items->sortBy(fn ($i) => $i->employee->full_name) as $i)
                    <tr class="border-b border-slate-100">
                        <td class="py-2">{{ $i->employee->full_name }}</td>
                        <td>{{ \App\Support\Money::fmt($i->base_salary) }}</td><td>{{ \App\Support\Money::fmt($i->allowances_total) }}</td><td>{{ \App\Support\Money::fmt($i->bonuses_total) }}</td>
                        <td>{{ \App\Support\Money::fmt($i->deductionsTotalMinor() / 100) }}</td><td>{{ \App\Support\Money::fmt($i->advances_total) }}</td>
                        <td class="font-semibold">{{ \App\Support\Money::fmt($i->net) }}</td><td>{{ \App\Support\Money::fmt($i->paid_amount) }}</td><td class="w-24"></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t-2 border-slate-400 font-bold"><td class="py-2">الإجمالي</td><td colspan="3">{{ \App\Support\Money::fmt($payroll->total_gross) }}</td><td>{{ \App\Support\Money::fmt($payroll->total_deductions) }}</td><td>{{ \App\Support\Money::fmt($payroll->total_advances) }}</td><td colspan="3">{{ \App\Support\Money::fmt($payroll->total_net) }}</td></tr></tfoot>
        </table>
        <div class="mt-12 grid grid-cols-3 gap-6 text-center"><div class="border-t border-slate-400 pt-2">إعداد</div><div class="border-t border-slate-400 pt-2">مراجعة</div><div class="border-t border-slate-400 pt-2">اعتماد المدير</div></div>
        <div class="no-print mt-8 text-center"><button type="button" onclick="window.print()" class="btn-primary">طباعة / حفظ PDF</button></div>
    </div>
</body>
</html>
