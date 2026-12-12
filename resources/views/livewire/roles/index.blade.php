<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">الأدوار والصلاحيات</h1>
        @can('roles.create')
            <a href="{{ route('roles.create') }}" class="btn-primary">إضافة دور</a>
        @endcan
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الدور</th>
                        <th class="th">عدد الصلاحيات</th>
                        <th class="th">عدد المستخدمين</th>
                        <th class="th">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($roles as $role)
                        @php $locked = $role->name === \App\Support\PermissionRegistry::SUPER_ADMIN; @endphp
                        <tr wire:key="role-{{ $role->id }}">
                            <td class="td font-medium">{{ \App\Support\PermissionRegistry::roleLabel($role->name) }}</td>
                            <td class="td">{{ $locked ? 'جميع الصلاحيات' : $role->permissions_count }}</td>
                            <td class="td">{{ $role->users_count }}</td>
                            <td class="td">
                                @if ($locked)
                                    <span class="text-xs text-slate-400">دور محمي</span>
                                @else
                                    <div class="flex gap-2">
                                        @can('roles.edit')
                                            <a href="{{ route('roles.edit', $role->id) }}" class="btn-secondary btn-sm">تعديل</a>
                                        @endcan
                                        @can('roles.delete')
                                            <button type="button" wire:click="delete({{ $role->id }})"
                                                    wire:confirm="حذف هذا الدور؟" class="btn-danger btn-sm">حذف</button>
                                        @endcan
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد أدوار.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
