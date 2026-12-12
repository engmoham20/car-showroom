<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-bold">الموردون</h1>
        @can('suppliers.create') <button type="button" wire:click="create" class="btn-primary">إضافة مورد</button> @endcan</div>
    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-3 p-5">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="lg:col-span-2"><label class="label">الاسم</label><input type="text" wire:model="name" class="input">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">الهاتف</label><input type="text" wire:model="phone" class="input" dir="ltr"></div>
                <div><label class="label">البريد</label><input type="email" wire:model="email" class="input" dir="ltr">@error('email') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="lg:col-span-2"><label class="label">العنوان</label><input type="text" wire:model="address" class="input"></div>
                <div class="lg:col-span-2"><label class="label">ملاحظات</label><input type="text" wire:model="notes" class="input"></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-slate-300">فعّال</label>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="cancel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif
    <div class="card mb-3 p-3"><input type="search" wire:model.live.debounce.400ms="search" class="input max-w-sm" placeholder="بحث بالاسم أو الهاتف"></div>
    <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
        <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">المورد</th><th class="th">الهاتف</th><th class="th">العنوان</th><th class="th">الرصيد المستحق له</th><th class="th">الحالة</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse ($suppliers as $s)
                <tr wire:key="sup-{{ $s->id }}"><td class="td font-medium">{{ $s->name }}</td><td class="td" dir="ltr">{{ $s->phone }}</td><td class="td">{{ $s->address }}</td>
                    <td class="td font-semibold {{ $balances[$s->id] > 0 ? 'text-red-600' : '' }}">{{ \App\Support\Money::fmt($balances[$s->id]) }}</td>
                    <td class="td">{{ $s->is_active ? 'فعّال' : 'معطل' }}</td>
                    <td class="td"><span class="flex gap-1"><a href="{{ route('suppliers.show', $s->id) }}" class="btn-secondary btn-sm">كشف الحساب</a>
                        @can('suppliers.edit') <button type="button" wire:click="edit({{ $s->id }})" class="btn-secondary btn-sm">تعديل</button> @endcan
                        @can('suppliers.delete') <button type="button" wire:click="delete({{ $s->id }})" wire:confirm="حذف المورد؟" class="btn-danger btn-sm">حذف</button> @endcan</span></td></tr>
            @empty <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">لا يوجد موردون.</td></tr> @endforelse
        </tbody></table></div></div>
</div>
