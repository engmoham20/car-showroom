<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">الخصومات والمكافآت والسلف</h1>
        @if (auth()->user()->can($tab === 'advances' ? 'payroll.approve' : 'payroll.create'))
            <button type="button" wire:click="openForm" class="btn-primary">{{ $tab === 'deductions' ? 'خصم جديد' : ($tab === 'bonuses' ? 'مكافأة جديدة' : 'صرف سلفة') }}</button>
        @endif
    </div>

    <div class="mb-4 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-700">
        @foreach (['deductions' => 'الخصومات', 'bonuses' => 'المكافآت', 'advances' => 'السلف'] as $k => $l)
            <button type="button" wire:click="setTab('{{ $k }}')" class="px-4 py-2 text-sm {{ $tab === $k ? 'border-b-2 border-brand-600 font-semibold text-brand-600' : 'text-slate-500' }}">{{ $l }}</button>
        @endforeach
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-4 space-y-3 p-5">
            <h2 class="font-semibold">{{ $tab === 'deductions' ? 'خصم على موظف' : ($tab === 'bonuses' ? 'مكافأة لموظف' : 'سلفة لموظف') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label">الموظف</label>
                    <select wire:model="employeeId" class="input"><option value="">اختر</option>@foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->full_name }} ({{ $e->employee_number }})</option> @endforeach</select>
                    @error('employeeId') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المبلغ</label>
                    <input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr">
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div><label class="label">التاريخ</label><input type="date" wire:model="date" class="input">@error('date') <p class="field-error">{{ $message }}</p> @enderror</div>
                @if ($tab === 'deductions')
                    <div><label class="label">النوع</label><select wire:model="type" class="input">@foreach ($deductionTypes as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                @endif
                @if ($tab === 'advances')
                    <div><label class="label">طريقة الصرف</label><select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                    <div><label class="label">القسط الشهري</label><input type="text" inputmode="decimal" wire:model="installment" class="input" dir="ltr">@error('installment') <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div><label class="label">ملاحظات</label><input type="text" wire:model="notes" class="input"></div>
                @else
                    <div class="sm:col-span-2"><label class="label">السبب</label><input type="text" wire:model="reason" class="input">@error('reason') <p class="field-error">{{ $message }}</p> @enderror</div>
                @endif
            </div>
            <p class="text-xs text-slate-500">
                @if ($tab === 'deductions') يُطبق الخصم تلقائياً في مسير الشهر عند اعتماده، ويُسجل مرة واحدة.
                @elseif ($tab === 'bonuses') تُضاف المكافأة إلى مسير الشهر عند اعتماده.
                @else تُصرف السلفة فوراً من الصندوق أو البنك، وتُستقطع أقساطها تلقائياً من المسيرات (القسط 0 = بدون استقطاع تلقائي). @endif
            </p>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="$set('showForm', false)" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    @if ($cancelAdvanceId)
        <div class="card mb-4 space-y-2 border-red-300 p-4">
            <p class="text-sm font-medium">إلغاء السلفة يعكس قيد صرفها (متاح قبل أي سداد).</p>
            <input type="text" wire:model="cancelReason" class="input" placeholder="سبب الإلغاء">
            @error('cancelReason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2"><button type="button" wire:click="confirmCancelAdvance" class="btn-danger btn-sm">تأكيد</button><button type="button" wire:click="$set('cancelAdvanceId', null)" class="btn-secondary btn-sm">تراجع</button></div>
        </div>
    @endif

    <div class="card mb-3 p-3">
        <select wire:model.live="filterEmployee" class="input max-w-xs"><option value="">كل الموظفين</option>@foreach ($allEmployees as $e) <option value="{{ $e->id }}">{{ $e->full_name }}</option> @endforeach</select>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    @if ($tab === 'advances')
                        <tr><th class="th">الموظف</th><th class="th">التاريخ</th><th class="th">المبلغ</th><th class="th">القسط</th><th class="th">المسدد</th><th class="th">المتبقي</th><th class="th">الحالة</th><th class="th"></th></tr>
                    @else
                        <tr><th class="th">الموظف</th><th class="th">التاريخ</th>@if ($tab === 'deductions') <th class="th">النوع</th> @endif<th class="th">المبلغ</th><th class="th">السبب</th><th class="th">الحالة</th><th class="th"></th></tr>
                    @endif
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($rows as $r)
                        @if ($tab === 'advances')
                            <tr wire:key="adv-{{ $r->id }}">
                                <td class="td">{{ $r->employee?->full_name }}</td><td class="td">{{ $r->advance_date->format('Y-m-d') }}</td>
                                <td class="td">{{ \App\Support\Money::fmt($r->amount) }}</td><td class="td">{{ \App\Support\Money::fmt($r->installment) }}</td>
                                <td class="td">{{ \App\Support\Money::fmt($r->repaid_amount) }}</td><td class="td">{{ \App\Support\Money::fmt($r->remainingMinor() / 100) }}</td>
                                <td class="td">{{ ['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة'][$r->status] ?? $r->status }}</td>
                                <td class="td">@can('payroll.approve') @if ($r->status === 'active' && (float) $r->repaid_amount == 0) <button type="button" wire:click="startCancelAdvance({{ $r->id }})" class="btn-danger btn-sm">إلغاء</button> @endif @endcan</td>
                            </tr>
                        @else
                            <tr wire:key="adj-{{ $tab }}-{{ $r->id }}">
                                <td class="td">{{ $r->employee?->full_name }}</td>
                                <td class="td">{{ ($tab === 'deductions' ? $r->deduction_date : $r->bonus_date)->format('Y-m-d') }}</td>
                                @if ($tab === 'deductions') <td class="td">{{ $deductionTypes[$r->type] ?? $r->type }}</td> @endif
                                <td class="td">{{ \App\Support\Money::fmt($r->amount) }}</td><td class="td">{{ $r->reason }}</td>
                                <td class="td">{{ ['pending' => 'معلق', 'applied' => 'مطبق', 'cancelled' => 'ملغى'][$r->status] ?? $r->status }}</td>
                                <td class="td">
                                    @can('payroll.edit')
                                        @if ($r->status === 'pending')
                                            <button type="button" wire:click="{{ $tab === 'deductions' ? 'cancelDeduction' : 'cancelBonus' }}({{ $r->id }})" wire:confirm="إلغاء السجل؟" class="btn-danger btn-sm">إلغاء</button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد سجلات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
