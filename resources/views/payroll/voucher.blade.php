<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>سند صرف راتب</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-surface p-6 font-sans text-slate-800">
    @php $item = $payment->item; $emp = $item->employee; @endphp
    <div class="mx-auto max-w-xl rounded-xl border border-slate-300 bg-white p-8 text-sm">
        <div class="mb-4 flex items-start justify-between border-b border-slate-200 pb-3">
            <div><h1 class="text-lg font-bold">{{ $showroom['showroom.name'] }}</h1><div class="text-xs text-slate-500">{{ $showroom['showroom.address'] }}</div></div>
            <div class="text-end"><h2 class="font-bold">سند صرف راتب</h2><div class="text-xs text-slate-500">رقم {{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }} · {{ $payment->payment_date->format('Y-m-d') }}</div></div>
        </div>
        <table class="w-full">
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">الموظف</td><td class="py-2 font-medium">{{ $emp->full_name }} ({{ $emp->employee_number }})</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">الوظيفة</td><td class="py-2">{{ $emp->jobTitle?->name ?? '—' }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">عن شهر</td><td class="py-2" dir="ltr">{{ $item->payroll->period }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">المبلغ المصروف</td><td class="py-2 text-lg font-bold">{{ \App\Support\Money::fmt($payment->amount) }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">طريقة الدفع</td><td class="py-2">{{ $methods[$payment->method] ?? $payment->method }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">صافي الراتب</td><td class="py-2">{{ \App\Support\Money::fmt($item->net) }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">إجمالي المصروف حتى الآن</td><td class="py-2">{{ \App\Support\Money::fmt($item->paid_amount) }}</td></tr>
            <tr class="border-b border-slate-100"><td class="py-2 text-slate-500">المتبقي</td><td class="py-2">{{ \App\Support\Money::fmt($item->remainingMinor() / 100) }}</td></tr>
            @if ($payment->notes) <tr><td class="py-2 text-slate-500">ملاحظات</td><td class="py-2">{{ $payment->notes }}</td></tr> @endif
        </table>
        <div class="mt-2 text-xs text-slate-500">صرفه: {{ $payment->payer?->name }}</div>
        <div class="mt-12 grid grid-cols-2 gap-8 text-center"><div class="border-t border-slate-400 pt-2">توقيع المستلم</div><div class="border-t border-slate-400 pt-2">المحاسب / الختم</div></div>
        <div class="no-print mt-8 text-center"><button type="button" onclick="window.print()" class="btn-primary">طباعة / حفظ PDF</button></div>
    </div>
</body>
</html>
