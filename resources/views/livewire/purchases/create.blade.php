<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between"><h1 class="text-xl font-bold">فاتورة شراء جديدة</h1><a href="{{ route('purchases.index') }}" class="btn-secondary btn-sm">رجوع</a></div>
    <form wire:submit="save" class="space-y-6">
        @error('form') <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror
        <div class="card p-5"><div class="grid gap-4 sm:grid-cols-3">
            <div><label class="label">المورد</label><select wire:model="supplier_id" class="input"><option value="">اختر</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select>@error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror</div>
            <div><label class="label">تصنيف المشتريات</label><select wire:model="category_id" class="input"><option value="">اختر</option>@foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach</select>@error('category_id') <p class="field-error">{{ $message }}</p> @enderror</div>
            <div><label class="label">التاريخ</label><input type="date" wire:model="purchase_date" class="input">@error('purchase_date') <p class="field-error">{{ $message }}</p> @enderror</div>
        </div></div>
        <div class="card p-5">
            <h2 class="mb-3 font-semibold">البنود</h2>
            @foreach ($items as $i => $row)
                <div class="mb-2 grid gap-2 sm:grid-cols-12" wire:key="pi-{{ $i }}">
                    <div class="sm:col-span-6"><input type="text" wire:model="items.{{ $i }}.description" class="input" placeholder="الصنف / الوصف"></div>
                    <div class="sm:col-span-2"><input type="text" inputmode="decimal" wire:model.live.debounce.300ms="items.{{ $i }}.quantity" class="input" dir="ltr" placeholder="الكمية">@error("items.$i.quantity") <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div class="sm:col-span-3"><input type="text" inputmode="decimal" wire:model.live.debounce.300ms="items.{{ $i }}.unit_cost" class="input" dir="ltr" placeholder="سعر الوحدة">@error("items.$i.unit_cost") <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div class="sm:col-span-1">@if (count($items) > 1) <button type="button" wire:click="removeItem({{ $i }})" class="text-sm text-red-600">حذف</button> @endif</div>
                </div>
            @endforeach
            <button type="button" wire:click="addItem" class="btn-secondary btn-sm">إضافة بند</button>
            <div class="mt-4 grid gap-4 sm:grid-cols-4">
                <div><label class="label">الخصم</label><input type="text" inputmode="decimal" wire:model.live.debounce.300ms="discount" class="input" dir="ltr">@error('discount') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-900/40"><div class="text-slate-500">الإجمالي قبل الخصم</div><strong>{{ \App\Support\Money::fmt($subtotal) }}</strong></div>
                <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-900/40"><div class="text-slate-500">الصافي</div><strong>{{ \App\Support\Money::fmt($total) }}</strong></div>
            </div>
        </div>
        <div class="card p-5">
            <h2 class="mb-3 font-semibold">الدفع</h2>
            @if ($canPay)
                <div class="grid gap-4 sm:grid-cols-3">
                    <div><label class="label">المدفوع الآن</label><input type="text" inputmode="decimal" wire:model="paid" class="input" dir="ltr">@error('paid') <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div><label class="label">طريقة الدفع</label><select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                </div>
            @else
                <p class="text-sm text-slate-500">الفاتورة تُسجَّل آجلة. تسجيل الدفعات يحتاج صلاحية اعتماد المشتريات.</p>
            @endif
            <div class="mt-4"><label class="label">ملاحظات</label><textarea wire:model="notes" rows="2" class="input"></textarea></div>
        </div>
        <div class="flex justify-end gap-2"><a href="{{ route('purchases.index') }}" class="btn-secondary">إلغاء</a><button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">حفظ الفاتورة</button></div>
    </form>
</div>
