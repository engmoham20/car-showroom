<div>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('reports.index') }}" class="text-xs text-brand-600 hover:underline">← مركز التقارير</a>
            <h1 class="text-xl font-bold">{{ $def['title'] }}</h1>
            <p class="text-sm text-slate-500">{{ $def['description'] }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canExport && $missing === [])
                @if ($canPdf)
                    <a href="{{ $pdfUrl }}" class="btn-primary btn-sm">تصدير PDF</a>
                @endif
                <a href="{{ $excelUrl }}" class="btn-primary btn-sm">تصدير Excel</a>
            @endif
            @if ($canPrint && $missing === [])
                <a href="{{ $printUrl }}" target="_blank" class="btn-secondary btn-sm">طباعة</a>
            @endif
        </div>
    </div>
    @if (! $canPdf && $canExport)
        <p class="mb-4 text-xs text-amber-700">تصدير PDF غير متاح حالياً؛ يتطلب تثبيت حزمة mPDF.</p>
    @endif

    {{-- الفلاتر --}}
    <form wire:submit="apply" class="card mb-4 p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($filterDefs as $fd)
                @php $k = $fd['key']; @endphp
                @if ($fd['type'] === 'range')
                    <div>
                        <label class="label">{{ $fd['label'] }}</label>
                        <select wire:model.live="filters.range" class="input">
                            @foreach ($ranges as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                        </select>
                    </div>
                    @if (($filters['range'] ?? '') === 'custom')
                        <div><label class="label">من</label><input type="date" wire:model="filters.from" class="input"></div>
                        <div><label class="label">إلى</label><input type="date" wire:model="filters.to" class="input"></div>
                    @endif
                @elseif ($fd['type'] === 'select')
                    <div>
                        <label class="label">{{ $fd['label'] }}@if (in_array($k, $def['required'] ?? [], true)) <span class="text-red-600">*</span> @endif</label>
                        <select wire:model="filters.{{ $k }}" class="input">
                            <option value="">{{ in_array($k, $def['required'] ?? [], true) ? 'اختر' : 'الكل' }}</option>
                            @foreach ($fd['options'] as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                        </select>
                    </div>
                @elseif ($fd['type'] === 'date')
                    <div><label class="label">{{ $fd['label'] }}</label><input type="date" wire:model="filters.{{ $k }}" class="input"></div>
                @elseif ($fd['type'] === 'month')
                    <div><label class="label">{{ $fd['label'] }}</label><input type="month" wire:model="filters.{{ $k }}" class="input"></div>
                @else
                    <div><label class="label">{{ $fd['label'] }}</label><input type="text" wire:model="filters.{{ $k }}" class="input"></div>
                @endif
            @endforeach
        </div>
        <div class="mt-3 flex gap-2">
            <button type="submit" class="btn-primary btn-sm">عرض التقرير</button>
            <button type="button" wire:click="resetFilters" class="btn-secondary btn-sm">إعادة الضبط</button>
        </div>
    </form>

    @if ($missing !== [])
        <div class="card p-8 text-center text-sm text-slate-500">اختر الفلاتر المطلوبة (المعلّمة بـ *) ثم اضغط «عرض التقرير».</div>
    @else
        <p class="mb-3 text-xs text-slate-500">الفترة: {{ $filterSet->rangeLabel }} · {{ now()->format('Y-m-d H:i') }}</p>

        @if ($result->summary)
            <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($result->summary as $s)
                    <div class="card p-4">
                        <p class="text-xs text-slate-500">{{ $s['label'] }}</p>
                        <p class="mt-1 text-xl font-bold text-brand-900 dark:text-white">{{ \App\Reports\ReportFormatter::cell($s['value'], $s['type'] ?? 'text') }}</p>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($result->chart && count($result->chart['labels']) > 0)
            <div class="card mb-4 p-4"><x-charts.bars :labels="$result->chart['labels']" :series="$result->chart['series']" /></div>
        @endif

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                    <thead class="bg-slate-50 dark:bg-slate-900/40">
                        <tr>@foreach ($result->columns as $c) <th class="th">{{ $c['label'] }}</th> @endforeach</tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse (array_slice($result->rows, 0, 500) as $i => $row)
                            @php $style = $row['_row'] ?? null; @endphp
                            <tr wire:key="r-{{ $i }}" class="{{ $style === 'section' ? 'bg-slate-100 font-bold dark:bg-slate-900/50' : ($style === 'total' ? 'font-bold' : '') }}">
                                @foreach ($result->columns as $c)
                                    <td class="td {{ in_array($c['type'], ['money', 'int', 'percent']) ? 'whitespace-nowrap' : '' }}" @if (in_array($c['type'], ['money', 'int', 'percent'])) dir="ltr" style="text-align: right" @endif>{{ \App\Reports\ReportFormatter::cell($row[$c['key']] ?? '', $c['type']) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($result->columns) }}" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد بيانات مطابقة للفلاتر.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($result->totals && $result->rows)
                        <tfoot class="bg-slate-50 font-bold dark:bg-slate-900/40">
                            <tr>
                                @foreach ($result->columns as $c)
                                    <td class="td whitespace-nowrap" @if (in_array($c['type'], ['money', 'int', 'percent'])) dir="ltr" style="text-align: right" @endif>{{ \App\Reports\ReportFormatter::cell($result->totals[$c['key']] ?? '', $c['type']) }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        @if (count($result->rows) > 500)
            <p class="mt-2 text-xs text-amber-700">عُرض أول 500 صف من {{ count($result->rows) }}. التصدير والطباعة يشملان كل الصفوف.</p>
        @endif
        @foreach ($result->notes as $note)
            <p class="mt-2 text-xs text-slate-500">• {{ $note }}</p>
        @endforeach
    @endif
</div>
