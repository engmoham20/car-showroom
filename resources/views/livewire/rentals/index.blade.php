<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">التأجير</h1>
        @can('rentals.create')
            <a href="{{ route('rentals.create') }}" class="btn-primary">عقد تأجير جديد</a>
        @endcan
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input lg:col-span-2" placeholder="بحث: رقم العقد، المستأجر، الهاتف، السيارة">
        <select wire:model.live="status" class="input" aria-label="حالة عقد التأجير">
            <option value="">كل الحالات</option>
            <option value="reserved">محجوز</option>
            <option value="active">نشط (مُسلَّم)</option>
            <option value="completed">منتهي</option>
            <option value="cancelled">ملغى</option>
        </select>
        @if ($employees->isNotEmpty())
            <select wire:model.live="employeeId" class="input" aria-label="الموظف المسؤول">
                <option value="">كل الموظفين</option>
                @foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->name }}</option> @endforeach
            </select>
        @endif
        <input type="date" wire:model.live="from" class="input" aria-label="من تاريخ">
        <input type="date" wire:model.live="to" class="input" aria-label="إلى تاريخ">
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="overdueOnly" class="rounded border-slate-300">
            <span>المتأخرة فقط</span>
        </label>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th scope="col" class="th">العقد</th>
                        <th scope="col" class="th">السيارة</th>
                        <th scope="col" class="th">المستأجر</th>
                        <th scope="col" class="th">من</th>
                        <th scope="col" class="th">إلى</th>
                        <th scope="col" class="th">المدة</th>
                        <th scope="col" class="th">الإجمالي</th>
                        <th scope="col" class="th">المدفوع</th>
                        <th scope="col" class="th">المتبقي</th>
                        <th scope="col" class="th">التأمين</th>
                        <th scope="col" class="th">الموظف</th>
                        <th scope="col" class="th">الحالة</th>
                        <th scope="col" class="th"><span class="sr-only">الإجراء</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($contracts as $c)
                        <tr wire:key="rc-{{ $c->id }}">
                            <td class="td" dir="ltr">{{ $c->contract_number }}</td>
                            <td class="td">{{ $c->car->displayName() }}<div class="text-xs text-slate-500" dir="ltr">{{ $c->car->internal_number }}</div></td>
                            <td class="td">{{ $c->renter_name }}<div class="text-xs text-slate-500" dir="ltr">{{ $c->renter_phone }}</div></td>
                            <td class="td whitespace-nowrap text-xs">{{ $c->start_at->format('Y-m-d H:i') }}</td>
                            <td class="td whitespace-nowrap text-xs">{{ $c->end_at->format('Y-m-d H:i') }}</td>
                            <td class="td">{{ $c->days }} يوم</td>
                            <td class="td">{{ \App\Support\Money::fmt($c->total_amount + $c->charges_total) }}</td>
                            <td class="td text-green-700">{{ \App\Support\Money::fmt($c->paid_amount) }}</td>
                            <td class="td text-red-700">{{ in_array($c->status, ['active', 'completed']) ? \App\Support\Money::fmt(max($c->balanceDueMinor(), 0) / 100) : '—' }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($c->deposit_received) }} / {{ \App\Support\Money::fmt($c->deposit_amount) }}</td>
                            <td class="td">{{ $c->employee?->name }}</td>
                            <td class="td">
                                @switch($c->status)
                                    @case('reserved') <span class="badge bg-amber-100 text-amber-700">محجوز</span> @break
                                    @case('active')
                                        @if ($c->isOverdue()) <span class="badge bg-red-100 text-red-700">متأخر</span>
                                        @else <span class="badge bg-blue-100 text-blue-700">نشط</span> @endif
                                        @break
                                    @case('completed') <span class="badge bg-green-100 text-green-700">منتهي</span> @break
                                    @default <span class="badge bg-slate-200 text-slate-600">ملغى</span>
                                @endswitch
                            </td>
                            <td class="td"><a href="{{ route('rentals.show', $c->id) }}" class="btn-secondary btn-sm">عرض</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد عقود.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $contracts->links() }}</div>
    </div>
</div>
