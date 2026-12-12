<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">فاتورة <span dir="ltr">{{ $sale->invoice_number }}</span></h1>
            <p class="text-sm text-slate-500">{{ $sale->sale_date->format('Y-m-d') }} · {{ $sale->employee?->name }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($sale->status === 'cancelled')
                <span class="badge self-center bg-slate-200 text-slate-600">ملغاة</span>
            @endif
            @can('sales.print')
                <a href="{{ route('sales.invoice', $sale->id) }}" target="_blank" class="btn-secondary btn-sm">طباعة الفاتورة</a>
            @endcan
            @can('sales.delete')
                @if ($sale->status === 'completed')
                    <button type="button" wire:click="$set('showCancel', true)" class="btn-danger btn-sm">إلغاء الفاتورة</button>
                @endif
            @endcan
            <a href="{{ route('sales.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    @if ($showCancel)
        <div class="card mb-4 space-y-3 border-red-300 p-4">
            <p class="text-sm font-medium">إلغاء الفاتورة يعكس قيودها ودفعاتها وتعود السيارة متاحة. المبالغ النقدية تُردّ من الصندوق (يلزم جلسة مفتوحة ورصيد كافٍ).</p>
            <input type="text" wire:model="cancelReason" class="input" placeholder="سبب الإلغاء (مطلوب)">
            @error('cancelReason') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="button" wire:click="cancelSale" wire:confirm="تأكيد إلغاء الفاتورة؟" class="btn-danger btn-sm">تأكيد الإلغاء</button>
                <button type="button" wire:click="$set('showCancel', false)" class="btn-secondary btn-sm">تراجع</button>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">السيارة</h2>
                <div class="flex gap-4">
                    @if ($sale->car->coverThumbnailUrl())
                        <img src="{{ $sale->car->coverThumbnailUrl() }}" alt="{{ $sale->car->displayName() }}" class="h-24 w-32 rounded object-cover" loading="lazy" decoding="async">
                    @endif
                    <div class="text-sm">
                        <a href="{{ route('cars.show', $sale->car->id) }}" class="font-semibold text-brand-600 hover:underline">{{ $sale->car->displayName() }}</a>
                        <div class="text-slate-500" dir="ltr">{{ $sale->car->internal_number }}</div>
                        <div>اللون: {{ $sale->car->color ?? '—' }}</div>
                        <div dir="ltr">VIN: {{ $sale->car->vin ?? '—' }}</div>
                    </div>
                </div>
            </div>

            <div class="card p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-semibold">بيانات المشتري</h2>
                    @can('sales.edit')
                        @if ($sale->status === 'completed' && ! $editBuyer)
                            <button type="button" wire:click="startEdit" class="btn-secondary btn-sm">تعديل</button>
                        @endif
                    @endcan
                </div>
                @if ($editBuyer)
                    <form wire:submit="saveBuyer" class="space-y-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><input type="text" wire:model="buyer_name" class="input" placeholder="الاسم">@error('buyer_name') <p class="field-error">{{ $message }}</p> @enderror</div>
                            <div><input type="text" wire:model="buyer_phone" class="input" dir="ltr" placeholder="الهاتف">@error('buyer_phone') <p class="field-error">{{ $message }}</p> @enderror</div>
                            <input type="text" wire:model="buyer_id_number" class="input" dir="ltr" placeholder="رقم الهوية">
                            <input type="text" wire:model="buyer_address" class="input" placeholder="العنوان">
                        </div>
                        <textarea wire:model="notes" rows="2" class="input" placeholder="ملاحظات"></textarea>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary btn-sm">حفظ</button>
                            <button type="button" wire:click="$set('editBuyer', false)" class="btn-secondary btn-sm">إلغاء</button>
                        </div>
                    </form>
                @else
                    <dl class="grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-slate-500">الاسم</dt><dd class="font-medium">{{ $sale->buyer_name }}</dd></div>
                        <div><dt class="text-slate-500">الهاتف</dt><dd class="font-medium" dir="ltr">{{ $sale->buyer_phone ?? '—' }}</dd></div>
                        <div><dt class="text-slate-500">رقم الهوية</dt><dd class="font-medium" dir="ltr">{{ $sale->buyer_id_number ?? '—' }}</dd></div>
                        <div><dt class="text-slate-500">العنوان</dt><dd class="font-medium">{{ $sale->buyer_address ?? '—' }}</dd></div>
                    </dl>
                    @if ($sale->notes) <p class="mt-3 whitespace-pre-line text-sm">{{ $sale->notes }}</p> @endif
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-3 font-semibold dark:border-slate-700">الدفعات</div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                        <thead class="bg-slate-50 dark:bg-slate-900/40">
                            <tr><th class="th">التاريخ</th><th class="th">المبلغ</th><th class="th">الطريقة</th><th class="th">المستلم</th><th class="th">ملاحظات</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @forelse ($sale->payments as $p)
                                <tr wire:key="pay-{{ $p->id }}">
                                    <td class="td">{{ $p->payment_date->format('Y-m-d') }}</td>
                                    <td class="td">{{ \App\Support\Money::fmt($p->amount) }}</td>
                                    <td class="td">{{ $methods[$p->method] ?? $p->method }}</td>
                                    <td class="td">{{ $p->receiver?->name }}</td>
                                    <td class="td">{{ $p->notes }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">لا توجد دفعات.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @can('sales.create')
                    @if ($sale->status === 'completed' && $sale->remainingMinor() > 0)
                        <form wire:submit="addPayment" class="grid gap-3 border-t border-slate-100 p-4 sm:grid-cols-4 dark:border-slate-700">
                            <div>
                                <input type="text" inputmode="decimal" wire:model="payAmount" class="input" dir="ltr" placeholder="المبلغ">
                                @error('payAmount') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <select wire:model="payMethod" class="input">
                                @foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                            </select>
                            <input type="date" wire:model="payDate" class="input">
                            <button type="submit" class="btn-primary">تسجيل دفعة</button>
                            <input type="text" wire:model="payNotes" class="input sm:col-span-4" placeholder="ملاحظات (اختياري)">
                        </form>
                    @endif
                @endcan
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">الملخص المالي</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">السعر</dt><dd>{{ \App\Support\Money::fmt($sale->list_price) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">الخصم</dt><dd>{{ \App\Support\Money::fmt($sale->discount) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-slate-700"><dt>المبلغ النهائي</dt><dd>{{ \App\Support\Money::fmt($sale->final_amount) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">المدفوع</dt><dd class="text-green-700">{{ \App\Support\Money::fmt($sale->paid_amount) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">المتبقي</dt><dd class="text-red-700">{{ \App\Support\Money::fmt($sale->remainingMinor() / 100) }}</dd></div>
                    @if ($canSeeProfit)
                        <div class="flex justify-between border-t border-slate-100 pt-2 dark:border-slate-700"><dt class="text-slate-500">تكلفة السيارة</dt><dd>{{ \App\Support\Money::fmt($sale->cost_at_sale) }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>الربح من البيع</dt><dd>{{ \App\Support\Money::fmt(($sale->final_amount) - ($sale->cost_at_sale)) }}</dd></div>
                    @endif
                </dl>
                <div class="mt-4 space-y-1 border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-700">
                    <div>قيد البيع: <span dir="ltr">{{ $sale->saleEntry?->entry_number }}</span></div>
                    <div>أنشأها: {{ $sale->creator?->name }}</div>
                    @if ($sale->status === 'cancelled')
                        <div class="text-red-600">ملغاة: {{ $sale->cancel_reason }} ({{ $sale->cancelled_at?->format('Y-m-d H:i') }})</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
