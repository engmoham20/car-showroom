<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">ميزان المراجعة</h1>
        <div class="flex items-center gap-2">
            <label class="text-sm text-slate-500">حتى تاريخ</label>
            <input type="date" wire:model.live="asOf" class="input w-44">
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">الكود</th>
                        <th class="th">الحساب</th>
                        <th class="th">إجمالي المدين</th>
                        <th class="th">إجمالي الدائن</th>
                        <th class="th">رصيد مدين</th>
                        <th class="th">رصيد دائن</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($data['rows'] as $row)
                        <tr>
                            <td class="td" dir="ltr">{{ $row['account']->code }}</td>
                            <td class="td">{{ $row['account']->name }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($row['debit'] / 100) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($row['credit'] / 100) }}</td>
                            <td class="td">{{ $row['debit_balance'] ? \App\Support\Money::fmt($row['debit_balance'] / 100) : '' }}</td>
                            <td class="td">{{ $row['credit_balance'] ? \App\Support\Money::fmt($row['credit_balance'] / 100) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد حركات حتى هذا التاريخ.</td></tr>
                    @endforelse
                </tbody>
                @if (count($data['rows']))
                    <tfoot class="bg-slate-50 font-semibold dark:bg-slate-900/40">
                        <tr>
                            <td class="td" colspan="4">الإجمالي</td>
                            <td class="td">{{ \App\Support\Money::fmt($data['total_debit'] / 100) }}</td>
                            <td class="td">{{ \App\Support\Money::fmt($data['total_credit'] / 100) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    @if (count($data['rows']))
        <p class="mt-3 text-sm {{ $data['balanced'] ? 'text-green-600' : 'text-red-600' }}">
            {{ $data['balanced'] ? 'الميزان متوازن.' : 'تحذير: الميزان غير متوازن، راجع القيود.' }}
        </p>
    @endif
</div>
