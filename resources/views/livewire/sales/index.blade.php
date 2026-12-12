<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">المبيعات</h1>
        @can('sales.create')
            <a href="{{ route('sales.create') }}" class="btn-primary">عملية بيع جديدة</a>
        @endcan
    </div>

    <div class="mb-4 grid gap-4 sm:grid-cols-3">
        <div class="card p-4"><p class="text-sm text-slate-500">إجمالي المبيعات (الفواتير السارية)</p><p class="mt-1 text-2xl font-bold">{{ \App\Support\Money::fmt($totalFinal) }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-500">المدفوع</p><p class="mt-1 text-2xl font-bold text-green-600">{{ \App\Support\Money::fmt($totalPaid) }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-500">المتبقي</p><p class="mt-1 text-2xl font-bold text-red-600">{{ \App\Support\Money::fmt($totalRemaining) }}</p></div>
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input lg:col-span-2" placeholder="بحث: رقم الفاتورة، المشتري، الهاتف، السيارة">
        <input type="date" wire:model.live="from" class="input" aria-label="من تاريخ">
        <input type="date" wire:model.live="to" class="input" aria-label="إلى تاريخ">
        @if ($employees->isNotEmpty())
            <select wire:model.live="employeeId" class="input">
                <option value="">كل الموظفين</option>
                @foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->name }}</option> @endforeach
            </select>
        @endif
        <select wire:model.live="paymentStatus" class="input">
            <option value="">كل حالات الدفع</option>
            <option value="unpaid">غير مدفوع</option>
            <option value="partial">مدفوع جزئياً</option>
            <option value="paid">مدفوع بالكامل</option>
        </select>
        <select wire:model.live="method" class="input">
            <option value="">كل طرق الدفع</option>
            @foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
        </select>
        <select wire:model.live="status" class="input">
            <option value="">كل الحالات</option>
            <option value="completed">سارية</option>
            <option value="cancelled">ملغاة</option>
        </select>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الفاتورة</th>
                        <th class="th">التاريخ</th>
                        <th class="th">السيارة</th>
                        <th class="th">المشتري</th>
                        <th class="th">السعر</th>
                        <th class="th">الخصم</th>
                        <th class="th">النهائي</th>
                        <th class="th">المدفوع</th>
                        <th class="th">المتبقي</th>
                        <th class="th">الموظف</th>
                        <th class="th">الحالة</th>
                        <th class="th"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($sales as $sale)
                        <tr wire:key="sale-{{ $sale->id }}" class="{{ $sale->status === 'cancelled' ? 'opacity-60' : '' }}">
                            <td class="td" dir="ltr">{{ $sale->invoice_number }}</td>
                            <td class="td whitespace-nowrap">{{ $sale->sale_date->format('Y-m-d') }}</td>
                            <td class="td">{{ $sale->car->displayName() }}<div class="text-xs text-slate-500" dir="ltr">{{ $sale->car->internal_number }}</div></td>
                            <td class="td">{{ $sale->buyer_name }}<div class="text-xs text-slate-500" dir="ltr">{{ $sale->buyer_phone }}</div></td>
                            <td class="td">{{ \App\Support\Money::fmt($sale->list_price) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($sale->discount) }}</td>
                            <td class="td font-semibold">{{ \App\Support\Money::fmt($sale->final_amount) }}</td>
                            <td class="td text-green-700">{{ \App\Support\Money::fmt($sale->paid_amount) }}</td>
                            <td class="td text-red-700">{{ \App\Support\Money::fmt($sale->remainingMinor() / 100) }}</td>
                            <td class="td">{{ $sale->employee?->name }}</td>
                            <td class="td">
                                @if ($sale->status === 'cancelled')
                                    <span class="badge bg-slate-200 text-slate-600">ملغاة</span>
                                @else
                                    @php $ps = $sale->paymentStatus(); @endphp
                                    <span class="badge {{ $ps === 'paid' ? 'bg-green-100 text-green-700' : ($ps === 'partial' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700') }}">
                                        {{ $ps === 'paid' ? 'مدفوعة' : ($ps === 'partial' ? 'جزئية' : 'غير مدفوعة') }}
                                    </span>
                                @endif
                            </td>
                            <td class="td"><a href="{{ route('sales.show', $sale->id) }}" class="btn-secondary btn-sm">عرض</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد عمليات بيع.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $sales->links() }}</div>
    </div>
</div>
