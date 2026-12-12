<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">مركز التقارير</h1>
            <p class="text-sm text-slate-500">تقارير شاملة لكل أجزاء النظام، بفلاتر متعددة، وتصدير PDF وExcel وطباعة.</p>
        </div>
        <input type="search" wire:model.live.debounce.300ms="search" class="input max-w-xs" placeholder="ابحث عن تقرير">
    </div>

    @forelse ($groups as $group => $reports)
        <h2 class="mb-3 mt-6 text-lg font-semibold text-brand-900 dark:text-white">{{ $group }}</h2>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($reports as $r)
                <a href="{{ route('reports.show', $r['key']) }}" class="card block p-4 transition hover:border-brand-600" wire:key="rep-{{ $r['key'] }}">
                    <div class="font-semibold">{{ $r['title'] }}</div>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ $r['description'] }}</p>
                </a>
            @endforeach
        </div>
    @empty
        <p class="py-10 text-center text-sm text-slate-500">لا توجد تقارير متاحة لصلاحياتك أو لا نتائج للبحث.</p>
    @endforelse
</div>
