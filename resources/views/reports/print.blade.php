<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $result->title }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } @page { size: A4 landscape; margin: 10mm; } }</style>
</head>
<body class="bg-surface p-4 font-sans text-slate-800">
    @php $isNum = fn ($c) => in_array($c['type'], ['money', 'int', 'percent'], true); @endphp
    <div class="mx-auto rounded-xl border border-slate-300 bg-white p-6 text-xs">
        <div class="mb-3 flex items-start justify-between border-b-2 border-brand-900 pb-2">
            <div class="flex items-center gap-3">
                @if ($meta['showroom']['showroom.logo'])
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($meta['showroom']['showroom.logo']) }}" alt="" class="h-12 w-12 object-contain">
                @endif
                <div>
                    <div class="text-base font-bold">{{ $meta['showroom']['showroom.name'] }}</div>
                    <div class="text-slate-500">{{ $meta['showroom']['showroom.address'] }}</div>
                </div>
            </div>
            <div class="text-end">
                <div class="text-base font-bold">{{ $result->title }}</div>
                <div class="text-slate-500">الفترة: {{ $meta['range'] }}</div>
                <div class="text-slate-500">{{ $meta['generated'] }} · {{ $meta['user'] }}</div>
            </div>
        </div>

        @if ($result->summary)
            <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($result->summary as $s)
                    <div class="rounded border border-slate-200 bg-slate-50 p-2 text-center"><div class="text-slate-500">{{ $s['label'] }}</div><div class="font-bold">{{ \App\Reports\ReportFormatter::cell($s['value'], $s['type'] ?? 'text') }}</div></div>
                @endforeach
            </div>
        @endif

        @if ($result->chart && count($result->chart['labels']) > 0)
            <div class="mb-3"><x-charts.bars :labels="$result->chart['labels']" :series="$result->chart['series']" :height="160" /></div>
        @endif

        <table class="w-full border-collapse">
            <thead><tr>@foreach ($result->columns as $c) <th class="border border-slate-300 bg-brand-900 px-2 py-1 text-white">{{ $c['label'] }}</th> @endforeach</tr></thead>
            <tbody>
                @foreach ($result->rows as $row)
                    @php $style = $row['_row'] ?? null; @endphp
                    <tr class="{{ $style === 'section' ? 'bg-slate-200 font-bold' : ($style === 'total' ? 'font-bold' : '') }}">
                        @foreach ($result->columns as $c)
                            <td class="border border-slate-200 px-2 py-1" @if ($isNum($c)) dir="ltr" style="text-align: right" @endif>{{ \App\Reports\ReportFormatter::cell($row[$c['key']] ?? '', $c['type']) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if ($result->totals && $result->rows)
                <tfoot><tr class="bg-slate-100 font-bold">
                    @foreach ($result->columns as $c)
                        <td class="border border-slate-300 px-2 py-1" @if ($isNum($c)) dir="ltr" style="text-align: right" @endif>{{ \App\Reports\ReportFormatter::cell($result->totals[$c['key']] ?? '', $c['type']) }}</td>
                    @endforeach
                </tr></tfoot>
            @endif
        </table>
        @foreach ($result->notes as $note) <p class="mt-2 text-slate-500">• {{ $note }}</p> @endforeach

        <div class="no-print mt-6 text-center"><button type="button" onclick="window.print()" class="btn-primary">طباعة / حفظ PDF</button></div>
    </div>
</body>
</html>
