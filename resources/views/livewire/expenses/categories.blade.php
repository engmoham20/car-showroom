<div class="mx-auto max-w-3xl">
    <div class="mb-6 flex items-center justify-between"><h1 class="text-xl font-bold">تصنيفات المصروفات</h1><a href="{{ route('expenses.index') }}" class="btn-secondary btn-sm">رجوع</a></div>
    @can('expenses.edit')
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-4">
            <div class="sm:col-span-1"><input type="text" wire:model="name" class="input" placeholder="اسم التصنيف">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
            <div class="sm:col-span-2"><select wire:model="account_id" class="input"><option value="">حساب المصروف</option>@foreach ($accounts as $a) <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option> @endforeach</select>@error('account_id') <p class="field-error">{{ $message }}</p> @enderror</div>
            <div class="flex items-center gap-2"><label class="flex items-center gap-1 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-slate-300">فعّال</label>
                <button type="submit" class="btn-primary btn-sm">{{ $editingId ? 'تحديث' : 'إضافة' }}</button>@if ($editingId) <button type="button" wire:click="cancel" class="btn-secondary btn-sm">إلغاء</button> @endif</div>
        </form>
    @endcan
    <div class="card overflow-hidden"><table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
        <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">التصنيف</th><th class="th">الحساب</th><th class="th">مصروفات</th><th class="th">الحالة</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @foreach ($categories as $c)
                <tr wire:key="cat-{{ $c->id }}"><td class="td font-medium">{{ $c->name }}</td><td class="td">{{ $c->account?->code }} - {{ $c->account?->name }}</td><td class="td">{{ $c->expenses_count }}</td>
                    <td class="td">{{ $c->is_active ? 'فعّال' : 'معطل' }}</td>
                    <td class="td">@can('expenses.edit')<span class="flex gap-1"><button type="button" wire:click="edit({{ $c->id }})" class="btn-secondary btn-sm">تعديل</button><button type="button" wire:click="delete({{ $c->id }})" wire:confirm="حذف التصنيف؟" class="btn-danger btn-sm">حذف</button></span>@endcan</td></tr>
            @endforeach
        </tbody></table></div>
</div>
