<div>
    <h1 class="mb-6 text-xl font-bold">مسير الرواتب</h1>

    @can('payroll.create')
        <form wire:submit="generate" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
            <div>
                <label class="label">الشهر</label>
                <input type="month" wire:model="period" class="input">
                @error('period') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn-primary">توليد / تحديث المسودة</button>
            <p class="text-xs text-slate-500">يحسب الراتب والبدلات والمكافآت والخصومات وأقساط السلف لكل موظف على رأس العمل.</p>
        </form>
    @endcan

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr><th class="th">الشهر</th><th class="th">الموظفون</th><th class="th">الإجمالي</th><th class="th">الخصومات</th><th class="th">السلف</th><th class="th">الصافي</th><th class="th">الحالة</th><th class="th"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($payrolls as $p)
                        <tr wire:key="pr-{{ $p->id }}">
                            <td class="td font-medium" dir="ltr">{{ $p->period }}</td>
                            <td class="td">{{ $p->items_count }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($p->total_gross) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($p->total_deductions) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($p->total_advances) }}</td>
                            <td class="td font-semibold">{{ \App\Support\Money::fmt($p->total_net) }}</td>
                            <td class="td"><span class="badge {{ $p->status === 'approved' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">{{ $p->status === 'approved' ? 'معتمد' : 'مسودة' }}</span></td>
                            <td class="td"><a href="{{ route('payroll.show', $p->id) }}" class="btn-secondary btn-sm">فتح</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد مسيرات بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
