<div>
    <h1 class="mb-6 text-xl font-bold">الأقسام والمسميات الوظيفية</h1>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="card p-5">
            <h2 class="mb-3 font-semibold">الأقسام</h2>
            @can('employees.manage')
                <form wire:submit="saveDept" class="mb-4 flex gap-2">
                    <div class="flex-1">
                        <input type="text" wire:model="deptName" class="input" placeholder="اسم القسم">
                        @error('deptName') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn-primary">{{ $editingDeptId ? 'تحديث' : 'إضافة' }}</button>
                </form>
            @endcan
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse ($departments as $d)
                    <li class="flex items-center justify-between py-2" wire:key="dept-{{ $d->id }}">
                        <span>{{ $d->name }} <span class="text-xs text-slate-400">({{ $d->employees_count }})</span></span>
                        @can('employees.manage')
                            <span class="flex gap-1">
                                <button type="button" wire:click="editDept({{ $d->id }})" class="btn-secondary btn-sm">تعديل</button>
                                <button type="button" wire:click="deleteDept({{ $d->id }})" wire:confirm="حذف القسم؟" class="btn-danger btn-sm">حذف</button>
                            </span>
                        @endcan
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-slate-500">لا توجد أقسام.</li>
                @endforelse
            </ul>
        </div>

        <div class="card p-5">
            <h2 class="mb-3 font-semibold">المسميات الوظيفية</h2>
            @can('employees.manage')
                <form wire:submit="saveTitle" class="mb-4 flex gap-2">
                    <div class="flex-1">
                        <input type="text" wire:model="titleName" class="input" placeholder="المسمى الوظيفي">
                        @error('titleName') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn-primary">{{ $editingTitleId ? 'تحديث' : 'إضافة' }}</button>
                </form>
            @endcan
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse ($titles as $t)
                    <li class="flex items-center justify-between py-2" wire:key="title-{{ $t->id }}">
                        <span>{{ $t->name }} <span class="text-xs text-slate-400">({{ $t->employees_count }})</span></span>
                        @can('employees.manage')
                            <span class="flex gap-1">
                                <button type="button" wire:click="editTitle({{ $t->id }})" class="btn-secondary btn-sm">تعديل</button>
                                <button type="button" wire:click="deleteTitle({{ $t->id }})" wire:confirm="حذف المسمى؟" class="btn-danger btn-sm">حذف</button>
                            </span>
                        @endcan
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-slate-500">لا توجد مسميات.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
