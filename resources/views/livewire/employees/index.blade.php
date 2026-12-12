<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">الموظفون</h1>
        <div class="flex gap-2">
            <a href="{{ route('hr.lookups') }}" class="btn-secondary">الأقسام والمسميات</a>
            @can('employees.create')
                <a href="{{ route('employees.create') }}" class="btn-primary">إضافة موظف</a>
            @endcan
        </div>
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="بحث: الاسم، الرقم الوظيفي، الهاتف">
        <select wire:model.live="departmentId" class="input">
            <option value="">كل الأقسام</option>
            @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
        </select>
        <select wire:model.live="status" class="input">
            <option value="">كل الحالات</option>
            @foreach ($statuses as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
        </select>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الصورة</th><th class="th">الاسم</th><th class="th">الرقم</th><th class="th">الهاتف</th>
                        <th class="th">الوظيفة</th><th class="th">القسم</th><th class="th">التعيين</th>
                        @if ($showSalary) <th class="th">الراتب الأساسي</th> @endif
                        <th class="th">الحالة</th><th class="th">المستخدم</th><th class="th">آخر دخول</th><th class="th"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($employees as $e)
                        <tr wire:key="emp-{{ $e->id }}">
                            <td class="td">
                                @if ($e->photoUrl()) <img src="{{ $e->photoUrl() }}" alt="" class="h-10 w-10 rounded-full object-cover">
                                @else <span class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-200 text-sm font-bold text-slate-600">{{ mb_substr($e->full_name, 0, 1) }}</span> @endif
                            </td>
                            <td class="td font-medium">{{ $e->full_name }}</td>
                            <td class="td" dir="ltr">{{ $e->employee_number }}</td>
                            <td class="td" dir="ltr">{{ $e->phone }}</td>
                            <td class="td">{{ $e->jobTitle?->name }}</td>
                            <td class="td">{{ $e->department?->name }}</td>
                            <td class="td whitespace-nowrap">{{ $e->hire_date?->format('Y-m-d') }}</td>
                            @if ($showSalary) <td class="td">{{ \App\Support\Money::fmt($e->base_salary) }}</td> @endif
                            <td class="td"><span class="badge {{ $e->status === 'active' ? 'bg-green-100 text-green-700' : ($e->status === 'on_leave' ? 'bg-amber-100 text-amber-700' : 'bg-slate-200 text-slate-600') }}">{{ $statuses[$e->status] ?? $e->status }}</span></td>
                            <td class="td" dir="ltr">{{ $e->user?->username }}</td>
                            <td class="td whitespace-nowrap text-xs">{{ $e->user?->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="td">
                                <div class="flex gap-1">
                                    <a href="{{ route('employees.show', $e->id) }}" class="btn-secondary btn-sm">الملف</a>
                                    @can('employees.edit') <a href="{{ route('employees.edit', $e->id) }}" class="btn-secondary btn-sm">تعديل</a> @endcan
                                    @can('employees.delete') <button type="button" wire:click="archive({{ $e->id }})" wire:confirm="أرشفة الموظف؟" class="btn-danger btn-sm">أرشفة</button> @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="px-4 py-10 text-center text-sm text-slate-500">لا يوجد موظفون.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $employees->links() }}</div>
    </div>
</div>
