<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-bold">المشتريات</h1>
        @can('purchases.create') <a href="{{ route('purchases.create') }}" class="btn-primary">فاتورة شراء جديدة</a> @endcan</div>
    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="رقم الفاتورة">
        <select wire:model.live="supplierId" class="input"><option value="">كل الموردين</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select>
        <select wire:model.live="status" class="input"><option value="">كل الحالات</option><option value="open">سارية</option><option value="cancelled">ملغاة</option></select>
        <select wire:model.live="paid" class="input"><option value="">كل حالات الدفع</option><option value="unpaid">غير مدفوعة</option><option value="partial">جزئية</option><option value="paid">مدفوعة</option></select>
        <input type="date" wire:model.live="from" class="input"><input type="date" wire:model.live="to" class="input">
    </div>
    <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
        <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">الفاتورة</th><th class="th">التاريخ</th><th class="th">المورد</th><th class="th">النوع</th><th class="th">الإجمالي</th><th class="th">المدفوع</th><th class="th">المتبقي</th><th class="th">الحالة</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse ($purchases as $p)
                <tr wire:key="pu-{{ $p->id }}" class="{{ $p->status === 'cancelled' ? 'opacity-60' : '' }}"><td class="td" dir="ltr">{{ $p->purchase_number }}</td><td class="td">{{ $p->purchase_date->format('Y-m-d') }}</td>
                    <td class="td">{{ $p->supplier?->name }}</td><td class="td">{{ $p->type === 'car' ? 'سيارة '.$p->car?->internal_number : 'مستلزمات' }}</td>
                    <td class="td font-semibold">{{ \App\Support\Money::fmt($p->total_amount) }}</td><td class="td text-green-700">{{ \App\Support\Money::fmt($p->paid_amount) }}</td>
                    <td class="td text-red-700">{{ $p->status === 'open' ? \App\Support\Money::fmt($p->remainingMinor() / 100) : '—' }}</td>
                    <td class="td">{{ $p->status === 'open' ? 'سارية' : 'ملغاة' }}</td><td class="td"><a href="{{ route('purchases.show', $p->id) }}" class="btn-secondary btn-sm">عرض</a></td></tr>
            @empty <tr><td colspan="9" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد فواتير.</td></tr> @endforelse
        </tbody></table></div><div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $purchases->links() }}</div></div>
</div>
