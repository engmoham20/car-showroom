<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-bold">كشف حساب: {{ $supplier->name }}</h1><p class="text-sm text-slate-500" dir="ltr">{{ $supplier->phone }}</p></div>
        <a href="{{ route('suppliers.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>
    <div class="card mb-6 p-5"><p class="text-sm text-slate-500">الرصيد المستحق للمورد</p><p class="mt-1 text-3xl font-bold {{ $balance > 0 ? 'text-red-600' : '' }}">{{ \App\Support\Money::fmt($balance) }}</p></div>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card p-5"><h2 class="mb-3 font-semibold">المشتريات</h2>
            @forelse ($purchases as $p)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700"><a href="{{ route('purchases.show', $p->id) }}" class="text-brand-600 hover:underline" dir="ltr">{{ $p->purchase_number }}</a>
                    <span>{{ $p->purchase_date->format('Y-m-d') }} · {{ \App\Support\Money::fmt($p->total_amount) }} · مدفوع {{ \App\Support\Money::fmt($p->paid_amount) }} {{ $p->status === 'cancelled' ? '(ملغاة)' : '' }}</span></div>
            @empty <p class="text-sm text-slate-500">لا توجد مشتريات.</p> @endforelse</div>
        <div class="card p-5"><h2 class="mb-3 font-semibold">الصيانة</h2>
            @forelse ($maintenance as $m)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700"><a href="{{ route('maintenance.show', $m->id) }}" class="text-brand-600 hover:underline" dir="ltr">{{ $m->record_number }}</a>
                    <span>{{ $m->car?->internal_number }} · {{ \App\Support\Money::fmt($m->cost) }} · مدفوع {{ \App\Support\Money::fmt($m->paid_amount) }}</span></div>
            @empty <p class="text-sm text-slate-500">لا توجد سجلات.</p> @endforelse</div>
        <div class="card p-5 lg:col-span-2"><h2 class="mb-3 font-semibold">الدفعات</h2>
            @forelse ($payments as $pm)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700"><span>{{ $pm->payment_date->format('Y-m-d') }} · {{ \App\Services\MoneyMovement::METHODS[$pm->method] ?? $pm->method }}</span><strong>{{ \App\Support\Money::fmt($pm->amount) }}</strong></div>
            @empty <p class="text-sm text-slate-500">لا توجد دفعات.</p> @endforelse</div>
    </div>
</div>
