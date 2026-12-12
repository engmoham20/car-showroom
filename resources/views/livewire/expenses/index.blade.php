<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">المصروفات</h1>
        <div class="flex gap-2">
            <a href="{{ route('expenses.categories') }}" class="btn-secondary">التصنيفات</a>
            @can('expenses.create') <button type="button" wire:click="openForm" class="btn-primary">مصروف جديد</button> @endcan
        </div>
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-4 p-5">
            <h2 class="font-semibold">تسجيل مصروف</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div><label class="label">التصنيف</label>
                    <select wire:model="category_id" class="input"><option value="">اختر</option>@foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach</select>
                    @error('category_id') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">المبلغ</label><input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr">@error('amount') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">التاريخ</label><input type="date" wire:model="expense_date" class="input">@error('expense_date') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">طريقة الدفع</label><select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                <div class="lg:col-span-2"><label class="label">الوصف</label><input type="text" wire:model="description" class="input">@error('description') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">السيارة (اختياري)</label>
                    <select wire:model="car_id" class="input"><option value="">—</option>@foreach ($cars as $car) <option value="{{ $car->id }}">{{ $car->internal_number }} - {{ $car->displayName() }}</option> @endforeach</select></div>
                <div><label class="label">الموظف (اختياري)</label>
                    <select wire:model="employee_id" class="input"><option value="">—</option>@foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->full_name }}</option> @endforeach</select></div>
                @if ($canDeduct)
                    <label class="flex items-center gap-2 text-sm lg:col-span-2"><input type="checkbox" wire:model="deduct_from_salary" class="rounded border-slate-300"><span>يُخصم من راتب الموظف (يُسجَّل ذمة عليه ويُسترد عند اعتماد المسير)</span></label>
                @endif
                <div><label class="label">مرفق (اختياري)</label><input type="file" wire:model="attachFile" class="block w-full text-xs">@error('attachFile') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">عنوان المرفق</label><input type="text" wire:model="attachTitle" class="input"></div>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save,attachFile">حفظ</button><button type="button" wire:click="$set('showForm', false)" class="btn-secondary">إلغاء</button></div>
        </form>
    @endif

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="رقم المصروف أو الوصف">
        <select wire:model.live="categoryId" class="input"><option value="">كل التصنيفات</option>@foreach ($allCategories as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach</select>
        <select wire:model.live="methodFilter" class="input"><option value="">كل طرق الدفع</option>@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
        <select wire:model.live="status" class="input"><option value="">كل الحالات</option><option value="posted">مسجل</option><option value="voided">ملغى</option></select>
        <input type="date" wire:model.live="from" class="input" aria-label="من"><input type="date" wire:model.live="to" class="input" aria-label="إلى">
        <div class="flex items-center text-sm sm:col-span-2">إجمالي المصروفات المسجلة (حسب الفلاتر): <strong class="mx-2 text-lg text-red-600">{{ \App\Support\Money::fmt($total) }}</strong></div>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">الرقم</th><th class="th">التاريخ</th><th class="th">التصنيف</th><th class="th">الوصف</th><th class="th">المبلغ</th><th class="th">الدفع</th><th class="th">الموظف</th><th class="th">السيارة</th><th class="th">سجله</th><th class="th">الحالة</th><th class="th"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($expenses as $e)
                        <tr wire:key="ex-{{ $e->id }}" class="{{ $e->status === 'voided' ? 'opacity-60' : '' }}">
                            <td class="td" dir="ltr">{{ $e->expense_number }}</td>
                            <td class="td whitespace-nowrap">{{ $e->expense_date->format('Y-m-d') }}</td>
                            <td class="td">{{ $e->category?->name }}</td>
                            <td class="td">{{ $e->description }}</td>
                            <td class="td font-semibold">{{ \App\Support\Money::fmt($e->amount) }}</td>
                            <td class="td">{{ $methods[$e->method] ?? $e->method }}</td>
                            <td class="td">{{ $e->employee?->full_name }} @if ($e->deduct_from_salary) <span class="badge bg-amber-100 text-amber-700">خصم</span> @endif</td>
                            <td class="td" dir="ltr">{{ $e->car?->internal_number }}</td>
                            <td class="td">{{ $e->creator?->name }}</td>
                            <td class="td"><span class="badge {{ $e->status === 'posted' ? 'bg-green-100 text-green-700' : 'bg-slate-200 text-slate-600' }}">{{ $e->status === 'posted' ? 'مسجل' : 'ملغى' }}</span></td>
                            <td class="td"><a href="{{ route('expenses.show', $e->id) }}" class="btn-secondary btn-sm">تفاصيل</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد مصروفات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $expenses->links() }}</div>
    </div>
</div>
