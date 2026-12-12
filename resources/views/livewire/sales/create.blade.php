<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">عملية بيع جديدة</h1>
        <a href="{{ route('sales.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" wire:confirm="تأكيد عملية البيع؟ ستُسجل القيود المحاسبية ويُقفل بيع السيارة." class="space-y-6">
        @error('form') <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">السيارة</h2>
            <select wire:model.live="car_id" class="input">
                <option value="">اختر السيارة المتاحة للبيع</option>
                @foreach ($cars as $car)
                    <option value="{{ $car->id }}">{{ $car->internal_number }} — {{ $car->displayName() }} @if ($car->color) — {{ $car->color }} @endif — {{ \App\Support\Money::fmt($car->sale_price) }}</option>
                @endforeach
            </select>
            @error('car_id') <p class="field-error">{{ $message }}</p> @enderror
            @if ($cars->isEmpty())
                <p class="mt-2 text-sm text-amber-700">لا توجد سيارات متاحة للبيع حالياً.</p>
            @endif
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">بيانات المشتري</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">الاسم</label>
                    <input type="text" wire:model="buyer_name" class="input">
                    @error('buyer_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم الهاتف</label>
                    <input type="text" wire:model="buyer_phone" class="input" dir="ltr">
                    @error('buyer_phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم الهوية (اختياري)</label>
                    <input type="text" wire:model="buyer_id_number" class="input" dir="ltr">
                </div>
                <div>
                    <label class="label">العنوان (اختياري)</label>
                    <input type="text" wire:model="buyer_address" class="input">
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">البيانات للتوثيق فقط، ولا يُنشأ حساب للمشتري.</p>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">المبالغ والدفع</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="label">تاريخ البيع</label>
                    <input type="date" wire:model="sale_date" class="input">
                    @error('sale_date') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">سعر البيع</label>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="price" class="input" dir="ltr">
                    @error('price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">الخصم</label>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="discount" class="input" dir="ltr">
                    @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المدفوع الآن</label>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="paid" class="input" dir="ltr">
                    @error('paid') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">طريقة الدفع</label>
                    <select wire:model="method" class="input">
                        @foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                    @error('method') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                @if ($employees->isNotEmpty())
                    <div>
                        <label class="label">الموظف المسؤول</label>
                        <select wire:model="employee_id" class="input">
                            @foreach ($employees as $e) <option value="{{ $e->id }}">{{ $e->name }}</option> @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <div class="mt-4 grid gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-2 dark:bg-slate-900/40">
                <div class="flex justify-between"><span class="text-slate-500">المبلغ النهائي</span><strong>{{ \App\Support\Money::fmt($finalAmount) }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">المتبقي</span><strong class="text-red-600">{{ \App\Support\Money::fmt($remaining) }}</strong></div>
            </div>

            <div class="mt-4">
                <label class="label">ملاحظات</label>
                <textarea wire:model="notes" rows="2" class="input"></textarea>
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('sales.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">تأكيد البيع</span>
                <span wire:loading wire:target="save">جارٍ الحفظ...</span>
            </button>
        </div>
    </form>
</div>
