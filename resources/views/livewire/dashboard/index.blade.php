<div>
    @php
        $fmt = fn ($v) => \App\Support\Money::fmt($v);
        $card = fn ($label, $value, $class = 'text-brand-900 dark:text-white') => compact('label', 'value', 'class');
    @endphp

    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">مرحباً، {{ auth()->user()->name }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-400">ملخص أعمال المعرض — {{ $d['rangeLabel'] }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <div>
                <label for="dashboard-range" class="label">الفترة</label>
                <select id="dashboard-range" wire:model.live="range" class="input">@foreach ($ranges as $v => $l) @if ($v !== 'all') <option value="{{ $v }}">{{ $l }}</option> @endif @endforeach</select>
            </div>
            @if ($range === 'custom')
                <div><label for="dashboard-from" class="label">من</label><input id="dashboard-from" type="date" wire:model.live="from" class="input"></div>
                <div><label for="dashboard-to" class="label">إلى</label><input id="dashboard-to" type="date" wire:model.live="to" class="input"></div>
            @endif
        </div>
    </div>

    {{-- السيارات --}}
    @isset($d['cars'])
        <h2 class="mb-2 text-sm font-semibold text-slate-500">السيارات</h2>
        <div class="mb-6 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ([['إجمالي السيارات', $d['cars']['total']], ['متاحة للبيع', $d['cars']['sale']], ['متاحة للتأجير', $d['cars']['rent']], ['مؤجرة حالياً', $d['cars']['rented']], ['تحت الصيانة', $d['cars']['maintenance']], ['مباعة (الإجمالي)', $d['cars']['sold_total']]] as [$l, $v])
                <div class="card p-4"><p class="text-xs text-slate-500">{{ $l }}</p><p class="mt-1 text-2xl font-bold text-brand-900 dark:text-white">{{ $v }}</p></div>
            @endforeach
        </div>
    @endisset

    {{-- المالية --}}
    <h2 class="mb-2 text-sm font-semibold text-slate-500">المؤشرات المالية للفترة</h2>
    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @isset($d['sales'])
            <div class="card p-4"><p class="text-xs text-slate-500">إجمالي المبيعات ({{ $d['sales']['count'] }} فاتورة)</p><p class="mt-1 text-xl font-bold">{{ $fmt($d['sales']['total']) }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">مستحقات المشترين (كل الفترات)</p><p class="mt-1 text-xl font-bold text-red-600">{{ $fmt($d['sales']['receivable']) }}</p></div>
        @endisset
        @isset($d['rentals'])
            <div class="card p-4"><p class="text-xs text-slate-500">إيرادات التأجير</p><p class="mt-1 text-xl font-bold">{{ $fmt($d['rentals']['revenue']) }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">تأجيرات نشطة / متأخرة</p><p class="mt-1 text-xl font-bold">{{ $d['rentals']['active'] }} <span class="text-red-600">/ {{ $d['rentals']['overdue'] }}</span></p></div>
        @endisset
        @isset($d['expenses'])
            <div class="card p-4"><p class="text-xs text-slate-500">المصروفات</p><p class="mt-1 text-xl font-bold text-red-600">{{ $fmt($d['expenses']['total']) }}</p></div>
        @endisset
        @isset($d['profit'])
            <div class="card p-4"><p class="text-xs text-slate-500">الإيرادات (محاسبياً)</p><p class="mt-1 text-xl font-bold">{{ $fmt($d['profit']['revenue']) }}</p></div>
            <div class="card p-4"><p class="text-xs text-slate-500">صافي الأرباح المحسوبة</p><p class="mt-1 text-xl font-bold {{ $d['profit']['net'] >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $fmt($d['profit']['net']) }}</p></div>
        @endisset
        @isset($d['cash'])
            <div class="card p-4"><p class="text-xs text-slate-500">رصيد الصندوق ({{ $d['cash']['open'] ? 'مفتوح' : 'مغلق' }})</p><p class="mt-1 text-xl font-bold">{{ $fmt($d['cash']['balance']) }}</p></div>
        @endisset
        @isset($d['rentals'])
            <div class="card p-4"><p class="text-xs text-slate-500">مستحقات المستأجرين</p><p class="mt-1 text-xl font-bold text-red-600">{{ $fmt($d['rentals']['receivable']) }}</p></div>
        @endisset
        @isset($d['payrollDue'])
            <div class="card p-4"><p class="text-xs text-slate-500">رواتب مستحقة غير مصروفة</p><p class="mt-1 text-xl font-bold text-amber-600">{{ $fmt($d['payrollDue']) }}</p></div>
        @endisset
        @isset($d['employees'])
            <div class="card p-4"><p class="text-xs text-slate-500">عدد الموظفين</p><p class="mt-1 text-xl font-bold">{{ $d['employees'] }}</p></div>
        @endisset
    </div>

    {{-- الرسوم البيانية --}}
    <div class="mb-6 grid gap-4 lg:grid-cols-2">
        @isset($d['salesChart']) <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">المبيعات الشهرية (آخر 12 شهراً)</h3><x-charts.bars :labels="$d['salesChart']['labels']" :series="$d['salesChart']['series']" /></div> @endisset
        @isset($d['profitChart']) <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">الإيرادات والمصروفات الشهرية</h3><x-charts.bars :labels="$d['profitChart']['labels']" :series="$d['profitChart']['series']" /></div> @endisset
        @isset($d['rentalsChart']) <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">إيرادات التأجير الشهرية</h3><x-charts.bars :labels="$d['rentalsChart']['labels']" :series="$d['rentalsChart']['series']" /></div> @endisset
        @isset($d['carsChart']) <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">توزيع السيارات حسب الحالة</h3><x-charts.bars :labels="$d['carsChart']['labels']" :series="$d['carsChart']['series']" /></div> @endisset
        @isset($d['brandChart']) <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">المبيعات حسب الماركة (للفترة)</h3><x-charts.bars :labels="$d['brandChart']['labels']" :series="$d['brandChart']['series']" /></div> @endisset
    </div>

    {{-- جداول مختصرة --}}
    <div class="grid gap-4 lg:grid-cols-2">
        @isset($d['latestSales'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">آخر عمليات البيع</h3><a href="{{ route('sales.index') }}" class="text-xs text-brand-600">الكل</a></div>
                @forelse ($d['latestSales'] as $s) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><a href="{{ route('sales.show', $s->id) }}" class="text-brand-600" dir="ltr">{{ $s->invoice_number }}</a><span>{{ $s->buyer_name }}</span><strong>{{ $fmt($s->final_amount) }}</strong></div>
                @empty <p class="text-sm text-slate-500">لا توجد عمليات.</p> @endforelse</div>
        @endisset
        @isset($d['latestRentals'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">آخر عمليات التأجير</h3><a href="{{ route('rentals.index') }}" class="text-xs text-brand-600">الكل</a></div>
                @forelse ($d['latestRentals'] as $c) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><a href="{{ route('rentals.show', $c->id) }}" class="text-brand-600" dir="ltr">{{ $c->contract_number }}</a><span>{{ $c->renter_name }}</span><span class="text-xs text-slate-500">{{ $c->start_at->format('Y-m-d') }}</span></div>
                @empty <p class="text-sm text-slate-500">لا توجد عقود.</p> @endforelse</div>
        @endisset
        @isset($d['latestPayments'])
            <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">آخر المدفوعات المستلمة</h3>
                @forelse ($d['latestPayments'] as $p) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><span dir="ltr">{{ $p->sale->invoice_number }}</span><span class="text-xs text-slate-500">{{ $p->payment_date->format('Y-m-d') }}</span><strong>{{ $fmt($p->amount) }}</strong></div>
                @empty <p class="text-sm text-slate-500">لا توجد مدفوعات.</p> @endforelse</div>
        @endisset
        @isset($d['latestExpenses'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">آخر المصروفات</h3><a href="{{ route('expenses.index') }}" class="text-xs text-brand-600">الكل</a></div>
                @forelse ($d['latestExpenses'] as $e) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><span>{{ $e->category?->name }}</span><span class="text-xs text-slate-500">{{ $e->description }}</span><strong>{{ $fmt($e->amount) }}</strong></div>
                @empty <p class="text-sm text-slate-500">لا توجد مصروفات.</p> @endforelse</div>
        @endisset
        @isset($d['latestCash'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">آخر حركات الصندوق</h3><a href="{{ route('cashbox.index') }}" class="text-xs text-brand-600">الصندوق</a></div>
                @forelse ($d['latestCash'] as $l) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><span class="truncate">{{ $l->entry->description }}</span><strong class="{{ (float) $l->debit > 0 ? 'text-green-700' : 'text-red-700' }}">{{ (float) $l->debit > 0 ? '+' : '-' }}{{ $fmt((float) $l->debit > 0 ? $l->debit : $l->credit) }}</strong></div>
                @empty <p class="text-sm text-slate-500">لا توجد حركات.</p> @endforelse</div>
        @endisset
        @isset($d['openMaintenance'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">سيارات تحتاج صيانة (سجلات مفتوحة)</h3><a href="{{ route('maintenance.index') }}" class="text-xs text-brand-600">الكل</a></div>
                @forelse ($d['openMaintenance'] as $m) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><a href="{{ route('maintenance.show', $m->id) }}" class="text-brand-600" dir="ltr">{{ $m->record_number }}</a><span>{{ $m->car->displayName() }}</span><span class="text-xs text-slate-500">{{ $m->maintenance_date->format('Y-m-d') }}</span></div>
                @empty <p class="text-sm text-slate-500">لا توجد سجلات مفتوحة.</p> @endforelse</div>
        @endisset
        @isset($d['endingSoon'])
            <div class="card p-4"><h3 class="mb-2 text-sm font-semibold">عقود قاربت على الانتهاء أو متأخرة</h3>
                @forelse ($d['endingSoon'] as $c) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><a href="{{ route('rentals.show', $c->id) }}" class="text-brand-600" dir="ltr">{{ $c->contract_number }}</a><span>{{ $c->car->displayName() }}</span><span class="text-xs {{ $c->isOverdue() ? 'text-red-600' : 'text-amber-600' }}">{{ $c->end_at->format('Y-m-d H:i') }}</span></div>
                @empty <p class="text-sm text-slate-500">لا توجد عقود قريبة الانتهاء.</p> @endforelse</div>
        @endisset
        @isset($d['payrollItems'])
            <div class="card p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">الرواتب المستحقة</h3><a href="{{ route('payroll.index') }}" class="text-xs text-brand-600">المسير</a></div>
                @forelse ($d['payrollItems'] as $i) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><span>{{ $i->employee->full_name }}</span><strong class="text-amber-700">{{ $fmt($i->remainingMinor() / 100) }}</strong></div>
                @empty <p class="text-sm text-slate-500">لا توجد رواتب مستحقة.</p> @endforelse</div>
        @endisset
        @isset($d['activity'])
            <div class="card p-4 lg:col-span-2"><div class="mb-2 flex justify-between"><h3 class="text-sm font-semibold">آخر أنشطة المستخدمين</h3><a href="{{ route('activity-logs.index') }}" class="text-xs text-brand-600">السجل</a></div>
                @forelse ($d['activity'] as $a) <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-700"><span>{{ $a->description ?? $a->action }}</span><span class="whitespace-nowrap text-xs text-slate-500">{{ $a->user?->name ?? '—' }} · {{ $a->created_at->format('Y-m-d H:i') }}</span></div>
                @empty <p class="text-sm text-slate-500">لا توجد أنشطة.</p> @endforelse</div>
        @endisset
    </div>
</div>
