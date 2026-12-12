<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-bold">مصروف <span dir="ltr">{{ $expense->expense_number }}</span></h1>
            <p class="text-sm text-slate-500">{{ $expense->expense_date->format('Y-m-d') }} · {{ $expense->creator?->name }}</p></div>
        <div class="flex gap-2">
            @can('expenses.delete') @if ($expense->status === 'posted') <button type="button" wire:click="$set('showVoid', true)" class="btn-danger btn-sm">إلغاء المصروف</button> @endif @endcan
            <a href="{{ route('expenses.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    @if ($showVoid)
        <form wire:submit="voidExpense" wire:confirm="تأكيد الإلغاء؟ يُعكس قيد المصروف." class="card mb-4 space-y-2 border-red-300 p-4">
            <input type="text" wire:model="reason" class="input" placeholder="سبب الإلغاء (مطلوب)">@error('reason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2"><button type="submit" class="btn-danger btn-sm">تأكيد</button><button type="button" wire:click="$set('showVoid', false)" class="btn-secondary btn-sm">تراجع</button></div>
        </form>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-5 lg:col-span-2">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">المبلغ</dt><dd class="text-xl font-bold">{{ \App\Support\Money::fmt($expense->amount) }}</dd></div>
                <div><dt class="text-slate-500">الحالة</dt><dd><span class="badge {{ $expense->status === 'posted' ? 'bg-green-100 text-green-700' : 'bg-slate-200 text-slate-600' }}">{{ $expense->status === 'posted' ? 'مسجل' : 'ملغى' }}</span></dd></div>
                <div><dt class="text-slate-500">التصنيف</dt><dd class="font-medium">{{ $expense->category?->name }} <span class="text-xs text-slate-400">({{ $expense->category?->account?->code }})</span></dd></div>
                <div><dt class="text-slate-500">طريقة الدفع</dt><dd class="font-medium">{{ \App\Services\MoneyMovement::METHODS[$expense->method] ?? $expense->method }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-500">الوصف</dt><dd class="font-medium">{{ $expense->description }}</dd></div>
                <div><dt class="text-slate-500">الموظف</dt><dd class="font-medium">{{ $expense->employee?->full_name ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">السيارة</dt><dd class="font-medium" dir="ltr">{{ $expense->car?->internal_number ?? '—' }}</dd></div>
                @if ($expense->deduct_from_salary)
                    <div class="sm:col-span-2 rounded-lg bg-amber-50 p-3 text-amber-900">خصم على راتب الموظف — حالة الخصم: {{ ['pending' => 'بانتظار اعتماد المسير', 'applied' => 'طُبق في المسير', 'cancelled' => 'ملغى'][$expense->deduction?->status] ?? '—' }}</div>
                @endif
                @if ($expense->status === 'voided') <div class="sm:col-span-2 text-red-600">أُلغي: {{ $expense->void_reason }} ({{ $expense->voided_at?->format('Y-m-d H:i') }})</div> @endif
            </dl>
        </div>
        @include('partials.attachments', ['attachments' => $expense->attachments, 'canAttach' => auth()->user()->can('expenses.create')])
    </div>
</div>
