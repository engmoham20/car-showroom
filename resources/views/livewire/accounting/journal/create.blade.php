<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">قيد يدوي جديد</h1>
        <a href="{{ route('journal.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="card space-y-4 p-5">
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="label">التاريخ</label>
                <input type="date" wire:model="date" class="input">
                @error('date') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label class="label">البيان</label>
                <input type="text" wire:model="description" class="input">
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-xs text-slate-500">
                        <th class="px-2 py-2 text-start">الحساب</th>
                        <th class="px-2 py-2 text-start">مدين</th>
                        <th class="px-2 py-2 text-start">دائن</th>
                        <th class="px-2 py-2 text-start">ملاحظة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $i => $line)
                        <tr wire:key="line-{{ $i }}">
                            <td class="px-2 py-1">
                                <select wire:model="lines.{{ $i }}.account_id" class="input min-w-48">
                                    <option value="">اختر الحساب</option>
                                    @foreach ($accounts as $a)
                                        <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>
                                    @endforeach
                                </select>
                                @error("lines.$i.account_id") <p class="field-error">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-2 py-1">
                                <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="lines.{{ $i }}.debit" class="input w-32" dir="ltr">
                                @error("lines.$i.debit") <p class="field-error">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-2 py-1">
                                <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="lines.{{ $i }}.credit" class="input w-32" dir="ltr">
                                @error("lines.$i.credit") <p class="field-error">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-2 py-1"><input type="text" wire:model="lines.{{ $i }}.description" class="input"></td>
                            <td class="px-2 py-1">
                                @if (count($lines) > 2)
                                    <button type="button" wire:click="removeLine({{ $i }})" class="text-red-600">حذف</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td class="px-2 py-2">الإجمالي</td>
                        <td class="px-2 py-2">{{ \App\Support\Money::fmt($totalDebit) }}</td>
                        <td class="px-2 py-2">{{ \App\Support\Money::fmt($totalCredit) }}</td>
                        <td colspan="2" class="px-2 py-2">
                            @if ($balanced)
                                <span class="badge bg-green-100 text-green-700">متوازن</span>
                            @else
                                <span class="badge bg-amber-100 text-amber-700">غير متوازن</span>
                            @endif
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @error('lines') <p class="field-error">{{ $message }}</p> @enderror

        <div class="flex items-center justify-between border-t border-slate-100 pt-4 dark:border-slate-700">
            <button type="button" wire:click="addLine" class="btn-secondary btn-sm">إضافة سطر</button>
            <button type="submit" class="btn-primary" @disabled(! $balanced)>ترحيل القيد</button>
        </div>
    </form>
</div>
