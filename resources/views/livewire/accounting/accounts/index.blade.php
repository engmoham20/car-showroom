<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">دليل الحسابات</h1>
        @can('accounting.create')
            <button type="button" wire:click="create" class="btn-primary">إضافة حساب</button>
        @endcan
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-4 p-5">
            <h2 class="font-semibold">{{ $editingId ? 'تعديل حساب' : 'حساب جديد' }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label">الكود</label>
                    <input type="text" wire:model="code" class="input" dir="ltr">
                    @error('code') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="lg:col-span-2">
                    <label class="label">اسم الحساب</label>
                    <input type="text" wire:model="name" class="input">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">النوع</label>
                    <select wire:model="type" class="input">
                        @foreach ($types as $t)
                            <option value="{{ $t->value }}">{{ $t->label() }}</option>
                        @endforeach
                    </select>
                    @error('type') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="lg:col-span-2">
                    <label class="label">الحساب الأب (رئيسي)</label>
                    <select wire:model="parent_id" class="input">
                        <option value="">بدون</option>
                        @foreach ($parents as $p)
                            <option value="{{ $p->id }}">{{ $p->code }} - {{ $p->name }}</option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 pt-6 text-sm">
                    <input type="checkbox" wire:model="is_postable" class="rounded border-slate-300">
                    <span>قابل للترحيل (حساب فرعي)</span>
                </label>
                <label class="flex items-center gap-2 pt-6 text-sm">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300">
                    <span>فعّال</span>
                </label>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="cancel" class="btn-secondary">إلغاء</button>
                <button type="submit" class="btn-primary">حفظ</button>
            </div>
        </form>
    @endif

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الكود</th>
                        <th class="th">الحساب</th>
                        <th class="th">النوع</th>
                        <th class="th">الرصيد</th>
                        <th class="th">الحالة</th>
                        <th class="th">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($accounts as $account)
                        <tr wire:key="acc-{{ $account->id }}" class="{{ $account->is_postable ? '' : 'bg-slate-50 font-semibold dark:bg-slate-900/30' }}">
                            <td class="td" dir="ltr">{{ $account->code }}</td>
                            <td class="td {{ $account->parent_id ? 'ps-8' : '' }}">{{ $account->name }}
                                @if ($account->is_system) <span class="badge bg-slate-100 text-slate-600">نظام</span> @endif
                            </td>
                            <td class="td">{{ $account->type->label() }}</td>
                            <td class="td">{{ $account->is_postable ? \App\Support\Money::fmt($balances[$account->id]) : '—' }}</td>
                            <td class="td">
                                @if ($account->is_active)
                                    <span class="badge bg-green-100 text-green-700">فعّال</span>
                                @else
                                    <span class="badge bg-red-100 text-red-700">معطل</span>
                                @endif
                            </td>
                            <td class="td">
                                @can('accounting.create')
                                    <button type="button" wire:click="edit({{ $account->id }})" class="btn-secondary btn-sm">تعديل</button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
