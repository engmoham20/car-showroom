<div>
    @php $approved = $payroll->status === 'approved'; @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">مسير رواتب <span dir="ltr">{{ $payroll->period }}</span></h1>
            <p class="text-sm text-slate-500">
                <span class="badge {{ $approved ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">{{ $approved ? 'معتمد' : 'مسودة' }}</span>
                @if ($approved) اعتمده {{ $payroll->approver?->name }} · {{ $payroll->approved_at?->format('Y-m-d H:i') }} @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('payroll.print') <a href="{{ route('payroll.sheet', $payroll->id) }}" target="_blank" class="btn-secondary btn-sm">طباعة المسير</a> @endcan
            @if (! $approved)
                @can('payroll.create') <button type="button" wire:click="regenerate" class="btn-secondary btn-sm">تحديث المسودة</button> @endcan
                @can('payroll.approve') <button type="button" wire:click="approve" wire:confirm="اعتماد المسير؟ سيُسجل قيد الاستحقاق وتُقفل الخصومات والسلف المطبقة." class="btn-primary btn-sm">اعتماد المسير</button> @endcan
            @else
                @can('payroll.approve') <button type="button" wire:click="reopen" wire:confirm="إعادة فتح المسير؟ يُعكس قيد الاستحقاق (ممنوع بعد أي صرف)." class="btn-danger btn-sm">إعادة فتح</button> @endcan
            @endif
            <a href="{{ route('payroll.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    <div class="mb-4 grid gap-4 sm:grid-cols-4">
        <div class="card p-4"><p class="text-sm text-slate-500">الإجمالي</p><p class="mt-1 text-xl font-bold">{{ \App\Support\Money::fmt($payroll->total_gross) }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-500">الخصومات</p><p class="mt-1 text-xl font-bold text-red-600">{{ \App\Support\Money::fmt($payroll->total_deductions) }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-500">أقساط السلف</p><p class="mt-1 text-xl font-bold text-amber-600">{{ \App\Support\Money::fmt($payroll->total_advances) }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-500">الصافي</p><p class="mt-1 text-xl font-bold text-green-600">{{ \App\Support\Money::fmt($payroll->total_net) }}</p></div>
    </div>

    @if ($payItemId)
        <form wire:submit="pay" class="card mb-4 space-y-3 p-4">
            <h2 class="font-semibold">صرف راتب</h2>
            <div class="grid gap-3 sm:grid-cols-4">
                <div><input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr" placeholder="المبلغ">@error('amount') <p class="field-error">{{ $message }}</p> @enderror</div>
                <select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                <input type="date" wire:model="date" class="input">
                <input type="text" wire:model="notes" class="input" placeholder="ملاحظات">
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">تأكيد الصرف</button><button type="button" wire:click="cancelPay" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الموظف</th><th class="th">الأساسي</th><th class="th">البدلات</th><th class="th">المكافآت</th>
                        <th class="th">الخصومات</th><th class="th">السلف</th><th class="th">الصافي</th><th class="th">المصروف</th><th class="th">المتبقي</th><th class="th"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($items as $i)
                        <tr wire:key="it-{{ $i->id }}">
                            <td class="td font-medium">{{ $i->employee->full_name }}<div class="text-xs text-slate-500">{{ $i->employee->department?->name }}</div></td>
                            <td class="td">{{ \App\Support\Money::fmt($i->base_salary) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($i->allowances_total) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($i->bonuses_total) }}</td>
                            <td class="td text-red-700">{{ \App\Support\Money::fmt($i->deductionsTotalMinor() / 100) }}</td>
                            <td class="td text-amber-700">{{ \App\Support\Money::fmt($i->advances_total) }}</td>
                            <td class="td font-semibold {{ (float) $i->net < 0 ? 'text-red-600' : '' }}">{{ \App\Support\Money::fmt($i->net) }}</td>
                            <td class="td text-green-700">{{ \App\Support\Money::fmt($i->paid_amount) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($i->remainingMinor() / 100) }}</td>
                            <td class="td">
                                <div class="flex gap-1">
                                    @if ($i->payments->isNotEmpty()) <button type="button" wire:click="toggleItem({{ $i->id }})" class="btn-secondary btn-sm">الدفعات</button> @endif
                                    @can('payroll.approve')
                                        @if ($approved && $i->remainingMinor() > 0) <button type="button" wire:click="startPay({{ $i->id }})" class="btn-primary btn-sm">صرف</button> @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                        @if ($openItemId === $i->id)
                            <tr wire:key="itp-{{ $i->id }}"><td colspan="10" class="bg-slate-50 px-6 py-3 dark:bg-slate-900/30">
                                @foreach ($i->payments as $pm)
                                    <div class="flex items-center justify-between py-1 text-sm">
                                        <span>{{ $pm->payment_date->format('Y-m-d') }} · {{ \App\Support\Money::fmt($pm->amount) }} · {{ $methods[$pm->method] ?? $pm->method }} · {{ $pm->payer?->name }}</span>
                                        @can('payroll.print') <a href="{{ route('payroll.voucher', $pm->id) }}" target="_blank" class="text-brand-600 hover:underline">سند الصرف</a> @endcan
                                    </div>
                                @endforeach
                            </td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @if (! $approved)
        <p class="mt-3 text-xs text-slate-500">المسودة قابلة للتحديث. الخصومات والمكافآت وأقساط السلف لا تُقفل إلا عند الاعتماد، فلا تُحتسب مرتين.</p>
    @endif
</div>
