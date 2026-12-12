<div>
    @php $isOpen = $record->status === 'open'; $isDone = $record->status === 'completed'; @endphp
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-bold">سجل صيانة <span dir="ltr">{{ $record->record_number }}</span></h1>
            <p class="text-sm text-slate-500">{{ $types[$record->type] ?? $record->type }} · {{ $record->maintenance_date->format('Y-m-d') }} · {{ $record->creator?->name }}</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($isOpen)
                @can('maintenance.create') <button type="button" wire:click="openPanel('complete')" class="btn-primary btn-sm">إنجاز الصيانة</button> @endcan
                @can('maintenance.edit') <button type="button" wire:click="openPanel('edit')" class="btn-secondary btn-sm">تعديل</button> @endcan
                @can('maintenance.delete') <button type="button" wire:click="openPanel('cancel')" class="btn-danger btn-sm">إلغاء</button> @endcan
            @endif
            <a href="{{ route('maintenance.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    @if ($panel === 'complete')
        <form wire:submit="complete" wire:confirm="تأكيد إنجاز الصيانة؟ تُسجَّل التكلفة مستحقة للورشة وتعود السيارة متاحة." class="card mb-4 space-y-3 p-5">
            <h2 class="font-semibold">إنجاز الصيانة بالتكلفة الفعلية</h2>
            <div class="grid gap-3 sm:grid-cols-3"><div><label class="label">التكلفة</label><input type="text" inputmode="decimal" wire:model="cost" class="input" dir="ltr">@error('cost') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="sm:col-span-2"><label class="label">ملاحظات</label><input type="text" wire:model="notes" class="input"></div></div>
            <p class="text-xs text-slate-500">{{ $record->capitalize ? 'ستُضاف التكلفة إلى تكلفة السيارة (مخزون).' : 'ستُحمَّل التكلفة على مصروفات الصيانة.' }}</p>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">إنجاز</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif
    @if ($panel === 'edit')
        <form wire:submit="saveEdit" class="card mb-4 space-y-3 p-5">
            <textarea wire:model="description" rows="2" class="input"></textarea>@error('description') <p class="field-error">{{ $message }}</p> @enderror
            <div class="grid gap-3 sm:grid-cols-3">
                <select wire:model="supplier_id" class="input"><option value="">— الورشة —</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select>
                <input type="text" wire:model="workshop_name" class="input" placeholder="اسم الورشة"><input type="date" wire:model="maintenance_date" class="input">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="capitalize" class="rounded border-slate-300">إضافة التكلفة إلى تكلفة السيارة</label>
            <input type="text" wire:model="notes" class="input" placeholder="ملاحظات">
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif
    @if ($panel === 'cancel')
        <form wire:submit="cancelRecord" class="card mb-4 space-y-2 border-red-300 p-4">
            <input type="text" wire:model="reason" class="input" placeholder="سبب الإلغاء">@error('reason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2"><button type="submit" class="btn-danger btn-sm">تأكيد الإلغاء</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">تراجع</button></div>
        </form>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-5"><dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">السيارة</dt><dd class="font-medium"><a href="{{ route('cars.show', $record->car_id) }}" class="text-brand-600 hover:underline">{{ $record->car->displayName() }}</a> <span dir="ltr">({{ $record->car->internal_number }})</span></dd></div>
                <div><dt class="text-slate-500">الحالة</dt><dd><span class="badge {{ ['open' => 'bg-amber-100 text-amber-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-slate-200 text-slate-600'][$record->status] }}">{{ ['open' => 'مفتوح', 'completed' => 'منجز', 'cancelled' => 'ملغى'][$record->status] }}</span></dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-500">وصف المشكلة</dt><dd class="whitespace-pre-line font-medium">{{ $record->description }}</dd></div>
                <div><dt class="text-slate-500">الورشة</dt><dd class="font-medium">{{ $record->supplier?->name ?? $record->workshop_name ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">معالجة التكلفة</dt><dd class="font-medium">{{ $record->capitalize ? 'تُضاف لتكلفة السيارة' : 'مصروف صيانة' }}</dd></div>
                @if ($record->notes) <div class="sm:col-span-2"><dt class="text-slate-500">ملاحظات</dt><dd>{{ $record->notes }}</dd></div> @endif
                @if ($record->status === 'cancelled') <div class="sm:col-span-2 text-red-600">ملغى: {{ $record->cancel_reason }}</div> @endif
            </dl></div>

            @if ($isDone)
                <div class="card overflow-hidden"><div class="border-b border-slate-100 px-5 py-3 font-semibold dark:border-slate-700">دفعات الورشة</div>
                    @forelse ($record->payments as $p) <div class="flex justify-between border-b border-slate-100 px-5 py-2 text-sm dark:border-slate-700" wire:key="mp-{{ $p->id }}"><span>{{ $p->payment_date->format('Y-m-d') }} · {{ $methods[$p->method] ?? $p->method }} · {{ $p->user?->name }}</span><strong>{{ \App\Support\Money::fmt($p->amount) }}</strong></div>
                    @empty <p class="px-5 py-4 text-sm text-slate-500">لا توجد دفعات.</p> @endforelse
                    @can('maintenance.approve') @if ($record->remainingMinor() > 0)
                        <form wire:submit="pay" class="grid gap-3 border-t border-slate-100 p-4 sm:grid-cols-4 dark:border-slate-700">
                            <div><input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr" placeholder="المبلغ">@error('amount') <p class="field-error">{{ $message }}</p> @enderror</div>
                            <select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                            <input type="date" wire:model="date" class="input"><button type="submit" class="btn-primary">تسجيل دفعة</button>
                        </form>
                    @endif @endcan
                </div>
            @endif
        </div>
        <div class="space-y-6">
            <div class="card p-5"><dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">التكلفة</dt><dd class="font-semibold">{{ $isDone ? \App\Support\Money::fmt($record->cost) : '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">المدفوع</dt><dd class="text-green-700">{{ \App\Support\Money::fmt($record->paid_amount) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">المتبقي</dt><dd class="text-red-700">{{ $isDone ? \App\Support\Money::fmt($record->remainingMinor() / 100) : '—' }}</dd></div>
            </dl></div>
            @include('partials.attachments', ['attachments' => $record->attachments, 'canAttach' => auth()->user()->can('maintenance.edit')])
        </div>
    </div>
</div>
