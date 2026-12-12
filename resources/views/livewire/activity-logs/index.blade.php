<div>
    <h1 class="mb-6 text-xl font-bold">سجل النشاطات</h1>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="بحث في الوصف" aria-label="بحث في وصف سجل النشاطات">
        <select wire:model.live="module" class="input" aria-label="القسم">
            <option value="">كل الأقسام</option>
            @foreach ($modules as $m)
                <option value="{{ $m }}">{{ $m }}</option>
            @endforeach
        </select>
        <select wire:model.live="userId" class="input" aria-label="المستخدم">
            <option value="">كل المستخدمين</option>
            @foreach ($users as $u)
                <option value="{{ $u->id }}">{{ $u->name }}</option>
            @endforeach
        </select>
        <input type="date" wire:model.live="from" class="input" aria-label="من تاريخ">
        <input type="date" wire:model.live="to" class="input" aria-label="إلى تاريخ">
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40">
                    <tr>
                        <th class="th">التاريخ</th>
                        <th class="th">المستخدم</th>
                        <th class="th">القسم</th>
                        <th class="th">العملية</th>
                        <th class="th">الوصف</th>
                        <th class="th">IP</th>
                        <th class="th">التفاصيل</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($logs as $log)
                        <tr wire:key="log-{{ $log->id }}">
                            <td class="td whitespace-nowrap text-xs">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                            <td class="td">{{ $log->user?->name ?? '—' }}</td>
                            <td class="td">{{ $log->module }}</td>
                            <td class="td">{{ $log->action }}</td>
                            <td class="td">{{ $log->description }}</td>
                            <td class="td text-xs" dir="ltr">{{ $log->ip_address }}</td>
                            <td class="td">
                                @if ($log->old_values || $log->new_values)
                                    <details class="text-xs">
                                        <summary class="cursor-pointer text-brand-600">عرض</summary>
                                        @if ($log->old_values)
                                            <div class="mt-1"><strong>قبل:</strong>
                                                <pre class="whitespace-pre-wrap" dir="ltr">{{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                        @if ($log->new_values)
                                            <div class="mt-1"><strong>بعد:</strong>
                                                <pre class="whitespace-pre-wrap" dir="ltr">{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                    </details>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد سجلات مطابقة.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">
            {{ $logs->links() }}
        </div>
    </div>
</div>
