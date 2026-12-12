<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-bold">الصيانة</h1>
        @can('maintenance.create') <button type="button" wire:click="openForm" class="btn-primary">سجل صيانة جديد</button> @endcan</div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-4 p-5">
            <h2 class="font-semibold">فتح سجل صيانة</h2>
            <p class="text-xs text-slate-500">تُصبح السيارة «تحت الصيانة» ولا تُباع ولا تُسلَّم للتأجير حتى إنجاز السجل أو إلغائه.</p>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="lg:col-span-2"><label class="label">السيارة</label>
                    <select wire:model="car_id" class="input"><option value="">اختر</option>@foreach ($cars as $car) <option value="{{ $car->id }}">{{ $car->internal_number }} — {{ $car->displayName() }} ({{ $car->status->label() }})</option> @endforeach</select>
                    @error('car_id') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">نوع الصيانة</label><select wire:model="type" class="input">@foreach ($types as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                <div class="sm:col-span-2 lg:col-span-3"><label class="label">وصف المشكلة</label><textarea wire:model="description" rows="2" class="input"></textarea>@error('description') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">الورشة (مورد مسجل)</label><select wire:model="supplier_id" class="input"><option value="">—</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select></div>
                <div><label class="label">أو اسم الورشة</label><input type="text" wire:model="workshop_name" class="input"></div>
                <div><label class="label">التاريخ</label><input type="date" wire:model="maintenance_date" class="input">@error('maintenance_date') <p class="field-error">{{ $message }}</p> @enderror</div>
                <label class="flex items-center gap-2 text-sm lg:col-span-3"><input type="checkbox" wire:model="capitalize" class="rounded border-slate-300"><span>إضافة التكلفة إلى تكلفة السيارة (للسيارات المخصصة للبيع)، وإلا تُحمَّل مصروف صيانة</span></label>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">فتح السجل</button><button type="button" wire:click="$set('showForm', false)" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.400ms="search" class="input" placeholder="رقم السجل، الوصف، السيارة">
        <select wire:model.live="status" class="input"><option value="">كل الحالات</option><option value="open">مفتوح</option><option value="completed">منجز</option><option value="cancelled">ملغى</option></select>
        <select wire:model.live="supplierFilter" class="input"><option value="">كل الورش</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select>
    </div>

    <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
        <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">السجل</th><th class="th">التاريخ</th><th class="th">السيارة</th><th class="th">النوع</th><th class="th">الورشة</th><th class="th">التكلفة</th><th class="th">المدفوع</th><th class="th">المتبقي</th><th class="th">الحالة</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse ($records as $r)
                <tr wire:key="mr-{{ $r->id }}"><td class="td" dir="ltr">{{ $r->record_number }}</td><td class="td">{{ $r->maintenance_date->format('Y-m-d') }}</td>
                    <td class="td">{{ $r->car->displayName() }}<div class="text-xs text-slate-500" dir="ltr">{{ $r->car->internal_number }}</div></td>
                    <td class="td">{{ $types[$r->type] ?? $r->type }}</td><td class="td">{{ $r->supplier?->name ?? $r->workshop_name }}</td>
                    <td class="td">{{ $r->status === 'completed' ? \App\Support\Money::fmt($r->cost) : '—' }}</td>
                    <td class="td text-green-700">{{ \App\Support\Money::fmt($r->paid_amount) }}</td>
                    <td class="td text-red-700">{{ $r->status === 'completed' ? \App\Support\Money::fmt($r->remainingMinor() / 100) : '—' }}</td>
                    <td class="td"><span class="badge {{ ['open' => 'bg-amber-100 text-amber-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-slate-200 text-slate-600'][$r->status] ?? '' }}">{{ ['open' => 'مفتوح', 'completed' => 'منجز', 'cancelled' => 'ملغى'][$r->status] ?? $r->status }}</span></td>
                    <td class="td"><a href="{{ route('maintenance.show', $r->id) }}" class="btn-secondary btn-sm">عرض</a></td></tr>
            @empty <tr><td colspan="10" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد سجلات صيانة.</td></tr> @endforelse
        </tbody></table></div><div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $records->links() }}</div></div>
</div>
