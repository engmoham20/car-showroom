<div>
    @php
        $tabs = ['personal' => 'البيانات الشخصية', 'job' => 'الوظيفية'];
        if ($canPayroll) { $tabs += ['salary' => 'الراتب والمستحقات', 'deductions' => 'الخصومات', 'advances' => 'السلف', 'bonuses' => 'المكافآت', 'payrolls' => 'سجل الرواتب']; }
        $tabs += ['operations' => 'العمليات المنفذة', 'documents' => 'المستندات', 'log' => 'سجل التعديلات'];
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            @if ($employee->photoUrl()) <img src="{{ $employee->photoUrl() }}" alt="" class="h-14 w-14 rounded-full object-cover">
            @else <span class="flex h-14 w-14 items-center justify-center rounded-full bg-slate-200 text-xl font-bold text-slate-600">{{ mb_substr($employee->full_name, 0, 1) }}</span> @endif
            <div>
                <h1 class="text-xl font-bold">{{ $employee->full_name }}</h1>
                <p class="text-sm text-slate-500"><span dir="ltr">{{ $employee->employee_number }}</span> · {{ $employee->jobTitle?->name }} · {{ $statuses[$employee->status] ?? $employee->status }}</p>
            </div>
        </div>
        <div class="flex gap-2">
            @can('employees.edit')
                @unless ($employee->trashed())
                    <a href="{{ route('employees.edit', $employee->id) }}" class="btn-secondary btn-sm">تعديل</a>
                    @if ($employee->status !== 'terminated')
                        <button type="button" wire:click="$set('showTerminate', true)" class="btn-danger btn-sm">إنهاء الخدمة</button>
                    @endif
                @endunless
            @endcan
            <a href="{{ route('employees.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    @if ($showTerminate)
        <form wire:submit="terminate" wire:confirm="تأكيد إنهاء خدمة الموظف؟" class="card mb-4 space-y-3 border-red-300 p-4">
            <h2 class="font-semibold">إنهاء الخدمة</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><input type="date" wire:model="terminationDate" class="input">@error('terminationDate') <p class="field-error">{{ $message }}</p> @enderror</div>
                <input type="text" wire:model="terminationReason" class="input" placeholder="السبب (اختياري)">
            </div>
            <p class="text-xs text-slate-500">يُستبعد من المسيرات القادمة. ولّد مسير آخر شهر له قبل الإنهاء.</p>
            <div class="flex gap-2"><button type="submit" class="btn-danger btn-sm">تأكيد</button><button type="button" wire:click="$set('showTerminate', false)" class="btn-secondary btn-sm">تراجع</button></div>
        </form>
    @endif

    <div class="mb-4 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-700">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" class="px-3 py-2 text-sm {{ $tab === $key ? 'border-b-2 border-brand-600 font-semibold text-brand-600' : 'text-slate-500' }}">{{ $label }}</button>
        @endforeach
    </div>

    <div class="card p-5">
        @if ($tab === 'personal')
            <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    'الاسم الكامل' => $employee->full_name, 'الجنس' => $genders[$employee->gender] ?? null,
                    'تاريخ الميلاد' => $employee->birth_date?->format('Y-m-d'), 'الحالة الاجتماعية' => $marital[$employee->marital_status] ?? null,
                    'الهاتف' => $employee->phone, 'هاتف إضافي' => $employee->phone2, 'البريد' => $employee->email,
                    'رقم الهوية' => $employee->national_id, 'العنوان' => $employee->address,
                ] as $label => $value)
                    <div><dt class="text-slate-500">{{ $label }}</dt><dd class="font-medium" dir="auto">{{ $value ?? '—' }}</dd></div>
                @endforeach
            </dl>

        @elseif ($tab === 'job')
            <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    'الرقم الوظيفي' => $employee->employee_number, 'المسمى الوظيفي' => $employee->jobTitle?->name, 'القسم' => $employee->department?->name,
                    'تاريخ التعيين' => $employee->hire_date?->format('Y-m-d'), 'نوع التوظيف' => $types[$employee->employment_type] ?? null,
                    'الحالة' => $statuses[$employee->status] ?? null, 'تاريخ إنهاء الخدمة' => $employee->termination_date?->format('Y-m-d'),
                    'اسم المستخدم' => $employee->user?->username, 'آخر دخول' => $employee->user?->last_login_at?->format('Y-m-d H:i'),
                ] as $label => $value)
                    <div><dt class="text-slate-500">{{ $label }}</dt><dd class="font-medium" dir="auto">{{ $value ?? '—' }}</dd></div>
                @endforeach
            </dl>
            @if ($employee->notes) <p class="mt-4 whitespace-pre-line text-sm">{{ $employee->notes }}</p> @endif

        @elseif ($tab === 'salary' && $canPayroll)
            <dl class="mb-4 grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">الراتب الأساسي</dt><dd class="text-lg font-bold">{{ \App\Support\Money::fmt($employee->base_salary) }}</dd></div>
                <div><dt class="text-slate-500">طريقة الصرف</dt><dd class="font-medium">{{ \App\Services\SaleService::METHODS[$employee->pay_method] ?? $employee->pay_method }}</dd></div>
                <div><dt class="text-slate-500">يوم الاستحقاق</dt><dd class="font-medium">{{ $employee->pay_day ?? '—' }}</dd></div>
            </dl>
            <h3 class="mb-2 font-semibold">البدلات الدورية</h3>
            @forelse ($employee->allowances as $a)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="al-{{ $a->id }}">
                    <span class="{{ $a->is_active ? '' : 'text-slate-400 line-through' }}">{{ $a->name }}: {{ \App\Support\Money::fmt($a->amount) }}</span>
                    @can('payroll.edit')
                        <span class="flex gap-1">
                            <button type="button" wire:click="toggleAllowance({{ $a->id }})" class="btn-secondary btn-sm">{{ $a->is_active ? 'إيقاف' : 'تفعيل' }}</button>
                            <button type="button" wire:click="removeAllowance({{ $a->id }})" wire:confirm="حذف البدل؟" class="btn-danger btn-sm">حذف</button>
                        </span>
                    @endcan
                </div>
            @empty
                <p class="text-sm text-slate-500">لا توجد بدلات.</p>
            @endforelse
            @can('payroll.edit')
                @unless ($employee->trashed())
                    <form wire:submit="addAllowance" class="mt-3 grid gap-2 sm:grid-cols-3">
                        <div><input type="text" wire:model="allowanceName" class="input" placeholder="اسم البدل (سكن، مواصلات...)">@error('allowanceName') <p class="field-error">{{ $message }}</p> @enderror</div>
                        <div><input type="text" inputmode="decimal" wire:model="allowanceAmount" class="input" dir="ltr" placeholder="المبلغ">@error('allowanceAmount') <p class="field-error">{{ $message }}</p> @enderror</div>
                        <button type="submit" class="btn-primary">إضافة بدل</button>
                    </form>
                @endunless
            @endcan

        @elseif ($tab === 'deductions' && $canPayroll)
            @php $dt = \App\Models\EmployeeDeduction::TYPES; @endphp
            <table class="min-w-full text-sm">
                <thead><tr class="text-xs text-slate-500"><th class="py-1 text-start">التاريخ</th><th class="text-start">النوع</th><th class="text-start">المبلغ</th><th class="text-start">السبب</th><th class="text-start">الحالة</th></tr></thead>
                <tbody>@forelse ($deductions as $d)
                    <tr class="border-t border-slate-100 dark:border-slate-700"><td class="py-2">{{ $d->deduction_date->format('Y-m-d') }}</td><td>{{ $dt[$d->type] ?? $d->type }}</td><td>{{ \App\Support\Money::fmt($d->amount) }}</td><td>{{ $d->reason }}</td><td>{{ ['pending' => 'معلق', 'applied' => 'مطبق', 'cancelled' => 'ملغى'][$d->status] ?? $d->status }}</td></tr>
                @empty <tr><td colspan="5" class="py-6 text-center text-slate-500">لا توجد خصومات.</td></tr> @endforelse</tbody>
            </table>

        @elseif ($tab === 'advances' && $canPayroll)
            <table class="min-w-full text-sm">
                <thead><tr class="text-xs text-slate-500"><th class="py-1 text-start">التاريخ</th><th class="text-start">المبلغ</th><th class="text-start">القسط</th><th class="text-start">المسدد</th><th class="text-start">المتبقي</th><th class="text-start">الحالة</th></tr></thead>
                <tbody>@forelse ($advances as $a)
                    <tr class="border-t border-slate-100 dark:border-slate-700"><td class="py-2">{{ $a->advance_date->format('Y-m-d') }}</td><td>{{ \App\Support\Money::fmt($a->amount) }}</td><td>{{ \App\Support\Money::fmt($a->installment) }}</td><td>{{ \App\Support\Money::fmt($a->repaid_amount) }}</td><td>{{ \App\Support\Money::fmt($a->remainingMinor() / 100) }}</td><td>{{ ['active' => 'قائمة', 'settled' => 'مسددة', 'cancelled' => 'ملغاة'][$a->status] ?? $a->status }}</td></tr>
                @empty <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد سلف.</td></tr> @endforelse</tbody>
            </table>

        @elseif ($tab === 'bonuses' && $canPayroll)
            <table class="min-w-full text-sm">
                <thead><tr class="text-xs text-slate-500"><th class="py-1 text-start">التاريخ</th><th class="text-start">المبلغ</th><th class="text-start">السبب</th><th class="text-start">الحالة</th></tr></thead>
                <tbody>@forelse ($bonuses as $b)
                    <tr class="border-t border-slate-100 dark:border-slate-700"><td class="py-2">{{ $b->bonus_date->format('Y-m-d') }}</td><td>{{ \App\Support\Money::fmt($b->amount) }}</td><td>{{ $b->reason }}</td><td>{{ ['pending' => 'معلقة', 'applied' => 'مطبقة', 'cancelled' => 'ملغاة'][$b->status] ?? $b->status }}</td></tr>
                @empty <tr><td colspan="4" class="py-6 text-center text-slate-500">لا توجد مكافآت.</td></tr> @endforelse</tbody>
            </table>

        @elseif ($tab === 'payrolls' && $canPayroll)
            <table class="min-w-full text-sm">
                <thead><tr class="text-xs text-slate-500"><th class="py-1 text-start">الشهر</th><th class="text-start">الإجمالي</th><th class="text-start">الخصومات والسلف</th><th class="text-start">الصافي</th><th class="text-start">المصروف</th><th class="text-start">الحالة</th></tr></thead>
                <tbody>@forelse ($payrollItems as $i)
                    <tr class="border-t border-slate-100 dark:border-slate-700"><td class="py-2"><a href="{{ route('payroll.show', $i->payroll_id) }}" class="text-brand-600 hover:underline">{{ $i->payroll->period }}</a></td><td>{{ \App\Support\Money::fmt($i->gross) }}</td><td>{{ \App\Support\Money::fmt($i->deductionsTotalMinor() / 100 + $i->advances_total) }}</td><td>{{ \App\Support\Money::fmt($i->net) }}</td><td>{{ \App\Support\Money::fmt($i->paid_amount) }}</td><td>{{ $i->payroll->status === 'approved' ? 'معتمد' : 'مسودة' }}</td></tr>
                @empty <tr><td colspan="6" class="py-6 text-center text-slate-500">لا يوجد سجل رواتب.</td></tr> @endforelse</tbody>
            </table>

        @elseif ($tab === 'operations')
            @if (! $employee->user_id)
                <p class="text-sm text-slate-500">الموظف غير مرتبط بحساب مستخدم.</p>
            @else
                @forelse ($operations as $o)
                    <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700"><div>{{ $o->description ?? $o->action }}</div><div class="text-xs text-slate-500">{{ $o->module }} · {{ $o->created_at->format('Y-m-d H:i') }}</div></div>
                @empty <p class="text-sm text-slate-500">لا توجد عمليات.</p> @endforelse
            @endif

        @elseif ($tab === 'documents')
            @forelse ($employee->documents as $doc)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="ed-{{ $doc->id }}">
                    <div><a href="{{ route('employees.documents.download', $doc->id) }}" class="font-medium text-brand-600 hover:underline">{{ $doc->title }}</a><div class="text-xs text-slate-500">{{ $doc->original_name }} · {{ $doc->uploader?->name }}</div></div>
                    @can('employees.edit') <button type="button" wire:click="deleteDocument({{ $doc->id }})" wire:confirm="حذف المستند؟" class="btn-danger btn-sm">حذف</button> @endcan
                </div>
            @empty <p class="text-sm text-slate-500">لا توجد مستندات.</p> @endforelse
            @can('employees.edit')
                @unless ($employee->trashed())
                    <form wire:submit="uploadDocument" class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-700">
                        <input type="text" wire:model="docTitle" class="input" placeholder="عنوان المستند (عقد، هوية...)">@error('docTitle') <p class="field-error">{{ $message }}</p> @enderror
                        <input type="file" wire:model="newDoc" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block w-full text-sm">@error('newDoc') <p class="field-error">{{ $message }}</p> @enderror
                        <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="newDoc,uploadDocument">رفع المستند</button>
                    </form>
                @endunless
            @endcan

        @elseif ($tab === 'log')
            @forelse ($logs as $l)
                <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700"><div>{{ $l->description ?? $l->action }}</div><div class="text-xs text-slate-500">{{ $l->user?->name ?? '—' }} · {{ $l->created_at->format('Y-m-d H:i') }}</div></div>
            @empty <p class="text-sm text-slate-500">لا توجد سجلات.</p> @endforelse
        @endif
    </div>
</div>
