<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">الصندوق</h1>
        <div class="flex gap-2">
            @if ($session)
                @can('cashbox.create')
                    <button type="button" wire:click="newTransaction" class="btn-primary">حركة جديدة</button>
                @endcan
                @can('cashbox.manage')
                    <button type="button" wire:click="startClose" class="btn-secondary">إغلاق الصندوق</button>
                @endcan
            @endif
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5">
            <p class="text-sm text-slate-500">الرصيد الحالي</p>
            <p class="mt-2 text-2xl font-bold text-brand-900 dark:text-white">{{ \App\Support\Money::fmt($balance) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-slate-500">مقبوضات اليوم</p>
            <p class="mt-2 text-2xl font-bold text-green-600">{{ \App\Support\Money::fmt($todayIn) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-slate-500">مدفوعات اليوم</p>
            <p class="mt-2 text-2xl font-bold text-red-600">{{ \App\Support\Money::fmt($todayOut) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-slate-500">حالة الصندوق</p>
            @if ($session)
                <p class="mt-2 font-bold text-green-600">مفتوح</p>
                <p class="text-xs text-slate-500">منذ {{ $session->opened_at->format('Y-m-d H:i') }} · رصيد افتتاحي {{ \App\Support\Money::fmt($session->opening_balance) }}</p>
            @else
                <p class="mt-2 font-bold text-slate-500">مغلق</p>
            @endif
        </div>
    </div>

    @if (! $session)
        @can('cashbox.manage')
            <div class="card mb-6 space-y-3 p-5">
                <h2 class="font-semibold">فتح الصندوق</h2>
                <p class="text-sm text-slate-500">الرصيد الافتتاحي يؤخذ تلقائياً من رصيد الصندوق في دفتر الأستاذ. لإدخال رصيد مبدئي استخدم حركة «تمويل الصندوق» بعد الفتح.</p>
                <input type="text" wire:model="openNotes" class="input max-w-md" placeholder="ملاحظات (اختياري)">
                <button type="button" wire:click="openCashbox" class="btn-primary">فتح الصندوق</button>
            </div>
        @endcan
    @endif

    @if ($showClose && $session)
        <form wire:submit="closeCashbox" wire:confirm="تأكيد إغلاق الصندوق؟" class="card mb-6 space-y-3 border-amber-300 p-5">
            <h2 class="font-semibold">إغلاق الصندوق</h2>
            <p class="text-sm text-slate-500">أدخل المبلغ النقدي المعدود فعلياً. أي فرق مع رصيد النظام يُسجل تلقائياً كعجز أو زيادة بقيد موثق.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label">المبلغ المعدود</label>
                    <input type="text" inputmode="decimal" wire:model="counted" class="input" dir="ltr">
                    @error('counted') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">ملاحظات</label>
                    <input type="text" wire:model="closeNotes" class="input">
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-danger">إغلاق</button>
                <button type="button" wire:click="$set('showClose', false)" class="btn-secondary">إلغاء</button>
            </div>
        </form>
    @endif

    @if ($showTxn && $session)
        <form wire:submit="saveTransaction" class="card mb-6 space-y-3 p-5">
            <h2 class="font-semibold">حركة جديدة</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label">نوع الحركة</label>
                    <select wire:model.live="type" class="input">
                        @foreach ($types as $key => $def)
                            <option value="{{ $key }}">{{ $def['label'] }}</option>
                        @endforeach
                    </select>
                    @error('type') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المبلغ</label>
                    <input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr">
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">التاريخ</label>
                    <input type="date" wire:model="date" class="input">
                    @error('date') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                @if ($counterKind === 'bank' || $counterKind === 'expense')
                    <div>
                        <label class="label">{{ $counterKind === 'bank' ? 'الحساب' : 'بند المصروف' }}</label>
                        <select wire:model="counter_id" class="input">
                            <option value="">اختر</option>
                            @foreach ($counterOptions as $opt)
                                <option value="{{ $opt->id }}">{{ $opt->code }} - {{ $opt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
            <div>
                <label class="label">الوصف</label>
                <input type="text" wire:model="description" class="input">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">حفظ الحركة</button>
                <button type="button" wire:click="$set('showTxn', false)" class="btn-secondary">إلغاء</button>
            </div>
        </form>
    @endif

    <div class="card mb-6 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
            <h2 class="font-semibold">حركات الصندوق</h2>
            <div class="flex items-center gap-2">
                <input type="date" wire:model.live="from" class="input w-40" aria-label="من تاريخ">
                <input type="date" wire:model.live="to" class="input w-40" aria-label="إلى تاريخ">
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">التاريخ</th>
                        <th class="th">رقم القيد</th>
                        <th class="th">البيان</th>
                        <th class="th">مقبوض</th>
                        <th class="th">مدفوع</th>
                        <th class="th">المستخدم</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($movements as $m)
                        <tr wire:key="mv-{{ $m->id }}">
                            <td class="td whitespace-nowrap">{{ $m->entry->entry_date->format('Y-m-d') }}</td>
                            <td class="td" dir="ltr">{{ $m->entry->entry_number }}</td>
                            <td class="td">{{ $m->entry->description }}</td>
                            <td class="td text-green-700">{{ (float) $m->debit > 0 ? \App\Support\Money::fmt($m->debit) : '' }}</td>
                            <td class="td text-red-700">{{ (float) $m->credit > 0 ? \App\Support\Money::fmt($m->credit) : '' }}</td>
                            <td class="td">{{ $m->entry->creator?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد حركات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $movements->links() }}</div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3 font-semibold dark:border-slate-700">آخر الجلسات</div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الفتح</th>
                        <th class="th">الإغلاق</th>
                        <th class="th">افتتاحي</th>
                        <th class="th">المتوقع</th>
                        <th class="th">المعدود</th>
                        <th class="th">الفرق</th>
                        <th class="th">الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($recentSessions as $s)
                        <tr wire:key="ss-{{ $s->id }}">
                            <td class="td text-xs">{{ $s->opened_at->format('Y-m-d H:i') }}<br>{{ $s->opener?->name }}</td>
                            <td class="td text-xs">{{ $s->closed_at?->format('Y-m-d H:i') ?? '—' }}<br>{{ $s->closer?->name }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($s->opening_balance) }}</td>
                            <td class="td">{{ $s->expected_balance !== null ? \App\Support\Money::fmt($s->expected_balance) : '—' }}</td>
                            <td class="td">{{ $s->counted_balance !== null ? \App\Support\Money::fmt($s->counted_balance) : '—' }}</td>
                            <td class="td {{ (float) $s->difference < 0 ? 'text-red-600' : ((float) $s->difference > 0 ? 'text-green-600' : '') }}">{{ $s->difference !== null ? \App\Support\Money::fmt($s->difference) : '—' }}</td>
                            <td class="td">{{ $s->status === 'open' ? 'مفتوحة' : 'مغلقة' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-500">لا توجد جلسات بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
