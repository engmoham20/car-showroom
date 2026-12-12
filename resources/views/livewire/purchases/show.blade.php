<div>
    @php $open = $purchase->status === 'open'; @endphp
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-bold">فاتورة شراء <span dir="ltr">{{ $purchase->purchase_number }}</span></h1><p class="text-sm text-slate-500">{{ $purchase->supplier?->name }} · {{ $purchase->purchase_date->format('Y-m-d') }}</p></div>
        <div class="flex gap-2">
            @can('purchases.delete') @if ($open && $purchase->type === 'general') <button type="button" wire:click="$set('showCancel', true)" class="btn-danger btn-sm">إلغاء الفاتورة</button> @endif @endcan
            <a href="{{ route('purchases.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>
    @if ($showCancel)
        <form wire:submit="cancelPurchase" wire:confirm="تأكيد إلغاء الفاتورة؟" class="card mb-4 space-y-2 border-red-300 p-4">
            <p class="text-sm">يُعكس قيد الفاتورة (ممنوع بعد أي دفعة).</p>
            <input type="text" wire:model="reason" class="input" placeholder="سبب الإلغاء">@error('reason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2"><button type="submit" class="btn-danger btn-sm">تأكيد</button><button type="button" wire:click="$set('showCancel', false)" class="btn-secondary btn-sm">تراجع</button></div>
        </form>
    @endif
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card overflow-hidden"><table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">البند</th><th class="th">الكمية</th><th class="th">السعر</th><th class="th">الإجمالي</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($purchase->items as $it) <tr wire:key="it-{{ $it->id }}"><td class="td">{{ $it->description }}</td><td class="td">{{ rtrim(rtrim($it->quantity, '0'), '.') }}</td><td class="td">{{ \App\Support\Money::fmt($it->unit_cost) }}</td><td class="td">{{ \App\Support\Money::fmt($it->total) }}</td></tr> @endforeach
                    @if ($purchase->type === 'car') <tr><td colspan="4" class="td">شراء السيارة {{ $purchase->car?->displayName() }} <a href="{{ route('cars.show', $purchase->car_id) }}" class="text-brand-600 hover:underline" dir="ltr">{{ $purchase->car?->internal_number }}</a></td></tr> @endif
                </tbody></table></div>
            <div class="card overflow-hidden"><div class="border-b border-slate-100 px-5 py-3 font-semibold dark:border-slate-700">الدفعات</div>
                @forelse ($purchase->payments as $p) <div class="flex justify-between border-b border-slate-100 px-5 py-2 text-sm dark:border-slate-700" wire:key="pp-{{ $p->id }}"><span>{{ $p->payment_date->format('Y-m-d') }} · {{ $methods[$p->method] ?? $p->method }} · {{ $p->user?->name }}</span><strong>{{ \App\Support\Money::fmt($p->amount) }}</strong></div>
                @empty <p class="px-5 py-4 text-sm text-slate-500">لا توجد دفعات.</p> @endforelse
                @can('purchases.approve') @if ($open && $purchase->remainingMinor() > 0)
                    <form wire:submit="pay" class="grid gap-3 border-t border-slate-100 p-4 sm:grid-cols-4 dark:border-slate-700">
                        <div><input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr" placeholder="المبلغ">@error('amount') <p class="field-error">{{ $message }}</p> @enderror</div>
                        <select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                        <input type="date" wire:model="date" class="input"><button type="submit" class="btn-primary">تسجيل دفعة</button>
                    </form>
                @endif @endcan
            </div>
        </div>
        <div class="space-y-6">
            <div class="card p-5"><dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">الإجمالي</dt><dd>{{ \App\Support\Money::fmt($purchase->subtotal) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">الخصم</dt><dd>{{ \App\Support\Money::fmt($purchase->discount) }}</dd></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-slate-700"><dt>الصافي</dt><dd>{{ \App\Support\Money::fmt($purchase->total_amount) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">المدفوع</dt><dd class="text-green-700">{{ \App\Support\Money::fmt($purchase->paid_amount) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">المتبقي</dt><dd class="text-red-700">{{ $open ? \App\Support\Money::fmt($purchase->remainingMinor() / 100) : '—' }}</dd></div>
                <div class="text-xs text-slate-500">التصنيف: {{ $purchase->category?->name ?? '—' }}</div>
                @if (! $open) <div class="text-xs text-red-600">ملغاة: {{ $purchase->cancel_reason }}</div> @endif
            </dl></div>
            @include('partials.attachments', ['attachments' => $purchase->attachments, 'canAttach' => auth()->user()->can('purchases.edit')])
        </div>
    </div>
</div>
