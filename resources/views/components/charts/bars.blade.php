@props(['labels' => [], 'series' => [], 'height' => 200])
@php
    $palette = ['#2563EB', '#06B6D4', '#DC2626', '#16A34A'];
    $n = max(count($labels), 1);
    $count = max(count($series), 1);
    $all = collect($series)->flatMap(fn ($s) => $s['values'])->all();
    $max = max(1, (float) max($all ?: [1]));
    $barGroupWidth = 24 * $count;
    $width = max($n * ($barGroupWidth + 16) + 28, 560);
    $slot = ($width - 28) / $n;
    $plotH = $height - 46;
@endphp
<div class="overflow-x-auto">
    <div class="mb-1 flex flex-wrap gap-3 text-xs text-slate-500">
        @foreach ($series as $i => $sr)
            <span class="inline-flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-full" style="background: {{ $palette[$i % 4] }}"></span>{{ $sr['name'] }}</span>
        @endforeach
    </div>
    <svg viewBox="0 0 {{ $width }} {{ $height }}" preserveAspectRatio="none" style="min-width: {{ min($width, 700) }}px; height: {{ $height }}px" class="w-full text-slate-500" role="img">
        <line x1="10" y1="{{ $plotH + 8 }}" x2="{{ $width - 10 }}" y2="{{ $plotH + 8 }}" stroke="currentColor" stroke-opacity="0.3" />
        @foreach ($labels as $i => $label)
            @foreach ($series as $j => $sr)
                @php
                    $v = max((float) ($sr['values'][$i] ?? 0), 0);
                    $h = $v > 0 ? max($v / $max * $plotH, 1) : 0;
                    $x = 14 + $i * $slot + ($slot - $barGroupWidth) / 2 + $j * 24;
                @endphp
                <rect x="{{ $x }}" y="{{ $plotH + 8 - $h }}" width="20" height="{{ $h }}" rx="2" fill="{{ $palette[$j % 4] }}"><title>{{ $sr['name'] }}: {{ number_format($v, 2) }}</title></rect>
            @endforeach
            <text x="{{ 14 + $i * $slot + $slot / 2 }}" y="{{ $height - 22 }}" font-size="9" text-anchor="middle" fill="currentColor">{{ \Illuminate\Support\Str::limit((string) $label, 10, '') }}</text>
        @endforeach
        <text x="12" y="12" font-size="9" fill="currentColor">{{ number_format($max, 0) }}</text>
    </svg>
</div>
