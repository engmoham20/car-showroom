<div class="mx-auto max-w-5xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <a href="{{ $carId ? route('cars.show', $carId) : route('cars.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        @error('form') <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror

        @if ($brands->isEmpty())
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                لا توجد ماركات بعد. أضف الماركات والموديلات أولاً من شاشة «الماركات والموديلات».
            </div>
        @endif

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">المعلومات الأساسية</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="label">الماركة</label>
                    <select wire:model.live="brand_id" class="input">
                        <option value="">اختر</option>
                        @foreach ($brands as $b) <option value="{{ $b->id }}">{{ $b->name }}</option> @endforeach
                    </select>
                    @error('brand_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">الموديل</label>
                    <select wire:model="car_model_id" class="input">
                        <option value="">اختر</option>
                        @foreach ($models as $m) <option value="{{ $m->id }}">{{ $m->name }}</option> @endforeach
                    </select>
                    @error('car_model_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">سنة الصنع</label>
                    <input type="text" inputmode="numeric" wire:model="year" class="input" dir="ltr">
                    @error('year') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم الهيكل (VIN)</label>
                    <input type="text" wire:model="vin" class="input" dir="ltr">
                    @error('vin') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم اللوحة</label>
                    <input type="text" wire:model="plate_number" class="input" dir="ltr">
                    @error('plate_number') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">اللون</label>
                    <input type="text" wire:model="color" class="input">
                    @error('color') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">نوع السيارة</label>
                    <select wire:model="body_type" class="input">
                        <option value="">—</option>
                        @foreach ($bodyTypes as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">الفئة</label>
                    <input type="text" wire:model="trim" class="input">
                </div>
                <div>
                    <label class="label">بلد المنشأ</label>
                    <input type="text" wire:model="origin_country" class="input">
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">المواصفات الفنية</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label">نوع المحرك</label>
                    <input type="text" wire:model="engine_type" class="input">
                </div>
                <div>
                    <label class="label">سعة المحرك</label>
                    <input type="text" wire:model="engine_capacity" class="input" dir="ltr" placeholder="2.5L">
                </div>
                <div>
                    <label class="label">نوع الوقود</label>
                    <select wire:model="fuel_type" class="input">
                        @foreach ($fuelTypes as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                    @error('fuel_type') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">ناقل الحركة</label>
                    <select wire:model="transmission" class="input">
                        @foreach ($transmissions as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                    @error('transmission') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">عدد الأسطوانات</label>
                    <input type="text" inputmode="numeric" wire:model="cylinders" class="input" dir="ltr">
                    @error('cylinders') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">عدد المقاعد</label>
                    <input type="text" inputmode="numeric" wire:model="seats" class="input" dir="ltr">
                    @error('seats') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">عدد الأبواب</label>
                    <input type="text" inputmode="numeric" wire:model="doors" class="input" dir="ltr">
                    @error('doors') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المسافة المقطوعة (كم)</label>
                    <input type="text" inputmode="numeric" wire:model="mileage" class="input" dir="ltr">
                    @error('mileage') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">الحالة</label>
                    <select wire:model="condition" class="input">
                        @foreach ($conditions as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                    @error('condition') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">المعلومات المالية</h2>

            @unless ($costEditable)
                <p class="mb-4 rounded-lg bg-slate-100 p-3 text-sm text-slate-600 dark:bg-slate-700 dark:text-slate-200">
                    تكلفة الشراء مسجلة محاسبياً ومقفلة. لتعديلها اعكس قيد الشراء من «القيود اليومية» أولاً.
                </p>
            @endunless

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label">سعر الشراء</label>
                    <input type="text" inputmode="decimal" wire:model="purchase_price" class="input" dir="ltr" @disabled(! $costEditable)>
                    @error('purchase_price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">تكاليف إضافية عند الشراء</label>
                    <input type="text" inputmode="decimal" wire:model="extra_costs" class="input" dir="ltr" @disabled(! $costEditable)>
                    @error('extra_costs') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">تاريخ الشراء</label>
                    <input type="date" wire:model="purchase_date" class="input">
                    @error('purchase_date') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المورد / مصدر السيارة</label>
                    <input type="text" wire:model="supplier_name" class="input">
                </div>

                @if ($costEditable)
                    <div class="sm:col-span-2">
                        <label class="label">مصدر دفع تكلفة الشراء <span class="text-xs text-slate-400">(مطلوب إذا كانت التكلفة أكبر من صفر)</span></label>
                        <select wire:model.live="payment_source" class="input">
                            <option value="">اختر</option>
                            @foreach ($sources as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                        </select>
                        @error('payment_source') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($payment_source === 'payable')
                        <div class="sm:col-span-2">
                            <label class="label">المورد (مطلوب للشراء الآجل)</label>
                            <select wire:model="supplier_id" class="input"><option value="">اختر المورد</option>@foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }}</option> @endforeach</select>
                            @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                @endif

                <div>
                    <label class="label">سعر البيع</label>
                    <input type="text" inputmode="decimal" wire:model="sale_price" class="input" dir="ltr">
                    @error('sale_price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">التأجير اليومي</label>
                    <input type="text" inputmode="decimal" wire:model="rent_daily" class="input" dir="ltr">
                    @error('rent_daily') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">التأجير الأسبوعي</label>
                    <input type="text" inputmode="decimal" wire:model="rent_weekly" class="input" dir="ltr">
                    @error('rent_weekly') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">التأجير الشهري</label>
                    <input type="text" inputmode="decimal" wire:model="rent_monthly" class="input" dir="ltr">
                    @error('rent_monthly') <p class="field-error">{{ $message }}</p> @enderror
                </div>

 <div>
                    <label class="label">مبلغ التأمين المالي (للتأجير)</label>
                    <input type="text" inputmode="decimal" wire:model="rent_deposit" class="input" dir="ltr">
                    @error('rent_deposit') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="is_for_sale" class="rounded border-slate-300">
                    <span>معروضة للبيع</span>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="is_for_rent" class="rounded border-slate-300">
                    <span>متاحة للتأجير</span>
                </label>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">معلومات إضافية</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">الوصف</label>
                    <textarea wire:model="description" rows="4" class="input"></textarea>
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">ملاحظات داخلية</label>
                    <textarea wire:model="internal_notes" rows="4" class="input"></textarea>
                    @error('internal_notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $carId ? route('cars.show', $carId) : route('cars.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">حفظ</span>
                <span wire:loading wire:target="save">جارٍ الحفظ...</span>
            </button>
        </div>
    </form>
</div>
