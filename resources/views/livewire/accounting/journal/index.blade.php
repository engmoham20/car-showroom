<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">القيود اليومية</h1>
        @can('accounting.create')
            <a href="{{ route('journal.create') }}" class="btn-primary">قيد يدوي جديد</a>
        @endcan
    </div>

    @if ($reverseId)
        <div class="card mb-4 space-y-3 border-amber-300 p-4">
            <p class="text-sm font-medium">عكس القيد: يُنشأ قيد معاكس موثق ولا يُحذف القيد الأصلي.</p>
            <input type="text" wire:model="reason" class="input" placeholder="سبب العكس (مطلوب)">
            @error('reason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="button" wire:click="confirmReverse" wire:confirm="تأكيد عكس القيد؟" class="btn-danger btn-sm">تأكيد العكس</button>
                <button type="button" wire:click="cancelReverse" class="btn-secondary btn-sm">إلغاء</button>
            </div>
        </div>
    @endif

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="رقم القيد أو البيان">
        <select wire:model.live="status" class="input">
            <option value="">كل الحالات</option>
            <option value="posted">مرحّل</option>
            <option value="reversed">معكوس</option>
        </select>
        <input type="date" wire:model.live="from" class="input" aria-label="من تاريخ">
        <input type="date" wire:model.live="to" class="input" aria-label="إلى تاريخ">
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">رقم القيد</th>
                        <th class="th">التاريخ</th>
                        <th class="th">البيان</th>
                        <th class="th">المبلغ</th>
                        <th class="th">المستخدم</th>
                        <th class="th">الحالة</th>
                        <th class="th">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($entries as $entry)
                        <tr wire:key="je-{{ $entry->id }}">
                            <td class="td" dir="ltr">{{ $entry->entry_number }}</td>
                            <td class="td whitespace-nowrap">{{ $entry->entry_date->format('Y-m-d') }}</td>
                            <td class="td">{{ $entry->description }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($entry->total_amount) }}</td>
                            <td class="td">{{ $entry->creator?->name }}</td>
                            <td class="td">
                                @if ($entry->status === 'posted')
                                    <span class="badge bg-green-100 text-green-700">مرحّل</span>
                                @else
                                    <span class="badge bg-slate-200 text-slate-600">معكوس</span>
                                @endif
                            </td>
                            <td class="td">
                                <div class="flex gap-2">
                                    <button type="button" wire:click="toggle({{ $entry->id }})" class="btn-secondary btn-sm">السطور</button>
                                    @can('accounting.approve')
                                        @if ($entry->status === 'posted' && $entry->reversal_of_id === null)
                                            <button type="button" wire:click="startReverse({{ $entry->id }})" class="btn-secondary btn-sm">عكس</button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                        @if ($openId === $entry->id && $openLines)
                            <tr wire:key="je-lines-{{ $entry->id }}">
                                <td colspan="7" class="bg-slate-50 px-6 py-3 dark:bg-slate-900/30">
                                    <table class="w-full text-sm">
                                        <thead>
                                            <tr class="text-xs text-slate-500">
                                                <th class="py-1 text-start">الحساب</th>
                                                <th class="py-1 text-start">مدين</th>
                                                <th class="py-1 text-start">دائن</th>
                                                <th class="py-1 text-start">ملاحظة</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($openLines as $line)
                                                <tr>
                                                    <td class="py-1">{{ $line->account->code }} - {{ $line->account->name }}</td>
                                                    <td class="py-1">{{ (float) $line->debit > 0 ? \App\Support\Money::fmt($line->debit) : '' }}</td>
                                                    <td class="py-1">{{ (float) $line->credit > 0 ? \App\Support\Money::fmt($line->credit) : '' }}</td>
                                                    <td class="py-1">{{ $line->description }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد قيود.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $entries->links() }}</div>
    </div>
</div>
