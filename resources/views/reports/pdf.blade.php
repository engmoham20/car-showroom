<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<style>
    body { font-family: dejavusans; direction: rtl; color: #1e293b; font-size: 9pt; }
    h1 { font-size: 14pt; margin: 0; color: #142b4a; }
    h2 { font-size: 11pt; margin: 2px 0 0 0; }
    .muted { color: #64748b; font-size: 8pt; }
    table.head { width: 100%; border-bottom: 2px solid #142b4a; margin-bottom: 6px; }
    table.sum { width: 100%; margin: 4px 0 6px 0; border-collapse: collapse; }
    table.sum td { border: 1px solid #cbd5e1; padding: 4px; background-color: #f8fafc; text-align: center; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.data th { background-color: #142b4a; color: #ffffff; padding: 4px; font-size: 8.5pt; border: 1px solid #142b4a; text-align: center; }
    table.data td { padding: 3px 4px; border: 1px solid #cbd5e1; font-size: 8.5pt; text-align: right; }
    tr.section td { background-color: #e2e8f0; font-weight: bold; }
    tr.total td { font-weight: bold; border-top: 2px solid #334155; }
    tr.totals td { background-color: #f1f5f9; font-weight: bold; border-top: 2px solid #142b4a; }
    td.num { direction: ltr; text-align: right; }
</style>
</head>
<body>
@php
    $logo = $meta['showroom']['showroom.logo'] ?? null;
    $logoPath = $logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($logo) ? \Illuminate\Support\Facades\Storage::disk('public')->path($logo) : null;
    $isNum = fn ($c) => in_array($c['type'], ['money', 'int', 'percent'], true);
@endphp
<table class="head">
    <tr>
        <td style="width: 70%;">
            <h1>{{ $meta['showroom']['showroom.name'] }}</h1>
            <div class="muted">{{ $meta['showroom']['showroom.address'] }} {{ $meta['showroom']['showroom.phone'] ? ' - '.$meta['showroom']['showroom.phone'] : '' }}</div>
            <h2>{{ $result->title }}</h2>
            <div class="muted">الفترة: {{ $meta['range'] }}</div>
        </td>
        <td style="width: 30%; text-align: left;">
            @if ($logoPath) <img src="{{ $logoPath }}" style="height: 50px;"> @endif
            <div class="muted">أُنشئ: {{ $meta['generated'] }}</div>
            <div class="muted">بواسطة: {{ $meta['user'] }}</div>
        </td>
    </tr>
</table>

@if ($result->summary)
    <table class="sum"><tr>
        @foreach ($result->summary as $s)
            <td><div class="muted">{{ $s['label'] }}</div><b>{{ \App\Reports\ReportFormatter::cell($s['value'], $s['type'] ?? 'text') }}</b></td>
        @endforeach
    </tr></table>
@endif

<table class="data">
    <thead><tr>@foreach ($result->columns as $c) <th>{{ $c['label'] }}</th> @endforeach</tr></thead>
    <tbody>
        @foreach ($result->rows as $row)
            @php $style = $row['_row'] ?? null; @endphp
            <tr class="{{ $style }}">
                @foreach ($result->columns as $c)
                    <td class="{{ $isNum($c) ? 'num' : '' }}">{{ \App\Reports\ReportFormatter::cell($row[$c['key']] ?? '', $c['type']) }}</td>
                @endforeach
            </tr>
        @endforeach
        @if ($result->totals && $result->rows)
            <tr class="totals">
                @foreach ($result->columns as $c)
                    <td class="{{ $isNum($c) ? 'num' : '' }}">{{ \App\Reports\ReportFormatter::cell($result->totals[$c['key']] ?? '', $c['type']) }}</td>
                @endforeach
            </tr>
        @endif
    </tbody>
</table>

@foreach ($result->notes as $note)
    <div class="muted" style="margin-top: 4px;">• {{ $note }}</div>
@endforeach
@if (empty($result->rows))
    <p style="text-align: center; margin-top: 20px;">لا توجد بيانات مطابقة للفلاتر.</p>
@endif
</body>
</html>
