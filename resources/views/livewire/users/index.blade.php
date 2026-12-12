<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">المستخدمون</h1>
        @can('users.create')
            <a href="{{ route('users.create') }}" class="btn-primary">إضافة مستخدم</a>
        @endcan
    </div>

    @if ($newPassword)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <div>
                كلمة المرور الجديدة للمستخدم <strong>{{ $newPasswordFor }}</strong>:
                <code class="mx-1 rounded bg-white px-2 py-1 font-mono text-base" dir="ltr">{{ $newPassword }}</code>
                <span class="block text-xs">تظهر مرة واحدة فقط، سلّمها للموظف بشكل آمن.</span>
            </div>
            <button type="button" wire:click="dismissPassword" class="btn-secondary btn-sm">إخفاء</button>
        </div>
    @endif

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="بحث بالاسم أو اسم المستخدم أو البريد">
        <select wire:model.live="role" class="input">
            <option value="">كل الأدوار</option>
            @foreach ($roles as $r)
                <option value="{{ $r->name }}">{{ \App\Support\PermissionRegistry::roleLabel($r->name) }}</option>
            @endforeach
        </select>
        <select wire:model.live="status" class="input">
            <option value="">كل الحالات</option>
            <option value="active">فعّال</option>
            <option value="inactive">معطل</option>
        </select>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الاسم</th>
                        <th class="th">اسم المستخدم</th>
                        <th class="th">الدور</th>
                        <th class="th">الحالة</th>
                        <th class="th">آخر دخول</th>
                        <th class="th">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($users as $user)
                        @php
                            $targetIsSuper = $user->isSuperAdmin();
                            $canManage = ! $targetIsSuper || $actorIsSuper;
                            $isSelf = auth()->id() === $user->id;
                        @endphp
                        <tr wire:key="user-{{ $user->id }}">
                            <td class="td">
                                <div class="font-medium">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500">{{ $user->email }}</div>
                            </td>
                            <td class="td" dir="ltr">{{ $user->username }}</td>
                            <td class="td">{{ \App\Support\PermissionRegistry::roleLabel($user->roles->first()?->name ?? '—') }}</td>
                            <td class="td">
                                @if ($user->is_active)
                                    <span class="badge bg-green-100 text-green-700">فعّال</span>
                                @else
                                    <span class="badge bg-red-100 text-red-700">معطل</span>
                                @endif
                            </td>
                            <td class="td whitespace-nowrap text-xs">{{ $user->last_login_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="td">
                                @if ($canManage)
                                    <div class="flex flex-wrap gap-2">
                                        @can('users.edit')
                                            <a href="{{ route('users.edit', $user->id) }}" class="btn-secondary btn-sm">تعديل</a>
                                            @unless ($isSelf)
                                                <button type="button" wire:click="toggleActive({{ $user->id }})"
                                                        wire:confirm="{{ $user->is_active ? 'تعطيل هذا الحساب؟' : 'تفعيل هذا الحساب؟' }}"
                                                        class="btn-secondary btn-sm">{{ $user->is_active ? 'تعطيل' : 'تفعيل' }}</button>
                                            @endunless
                                            <button type="button" wire:click="resetPassword({{ $user->id }})"
                                                    wire:confirm="سيتم توليد كلمة مرور جديدة لهذا المستخدم. متابعة؟"
                                                    class="btn-secondary btn-sm">إعادة تعيين كلمة المرور</button>
                                        @endcan
                                        @can('users.delete')
                                            @unless ($isSelf)
                                                <button type="button" wire:click="delete({{ $user->id }})"
                                                        wire:confirm="حذف هذا المستخدم؟ لا يمكن التراجع من الواجهة."
                                                        class="btn-danger btn-sm">حذف</button>
                                            @endunless
                                        @endcan
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد نتائج مطابقة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">
            {{ $users->links() }}
        </div>
    </div>
</div>
