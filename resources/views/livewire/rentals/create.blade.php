<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">عقد تأجير جديد</h1>
        <a href="{{ route('rentals.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        @error('form') <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">السيارة والفترة</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-3">
                    <select wire:model.live="car_id" class="input">
                        <option value="">اختر السيارة المتاحة للتأجير</option>
                        @foreach ($cars as $car)
                            <option value="{{ $car->id }}">{{ $car->internal_number }} — {{ $car->displayName() }} — {{ \App\Support\Money::fmt($car->rent_daily) }}/يوم @if ($car->status->value === 'rented') (مؤجرة حالياً) @endif</option>
                        @endforeach
                    </select>
                    @error('car_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">بداية التأجير</label>
                    <input type="datetime-local" wire:model.live="start_at" class="input">
                    @error('start_at') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">نهاية التأجير (التسليم المتوقع)</label>
                    <input type="datetime-local" wire:model.live="end_at" class="input">
                    @error('end_at') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">الخصم</label>
                    <input type="text" inputmode="decimal" wire:model.live.debounce.300ms="discount" class="input" dir="ltr">
                    @error('discount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($conflict)
                <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $conflict }}</p>
            @endif

            @if ($preview)
                <div class="mt-4 grid gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-3 dark:bg-slate-900/40">
                    <div class="flex justify-between"><span class="text-slate-500">المدة</span><strong>{{ $preview['days'] }} يوم</strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">قيمة الإيجار</span><strong>{{ \App\Support\Money::fmt($preview['subtotal']) }}</strong></div>
                    <div class="flex justify-between"><span class="text-slate-500">بعد الخصم</span><strong>{{ \App\Support\Money::fmt($preview['total']) }}</strong></div>
                </div>
                <p class="mt-2 text-xs text-slate-500">السعر يُحسب بالخادم من أسعار السيارة (شهري ثم أسبوعي ثم يومي) وقت الحفظ.</p>
            @endif
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">بيانات المستأجر</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">الاسم</label>
                    <input type="text" wire:model="renter_name" class="input">
                    @error('renter_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم الهاتف</label>
                    <input type="text" wire:model="renter_phone" class="input" dir="ltr">
                    @error('renter_phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">رقم الهوية / الوثيقة</label>
                    <input type="text" wire:model="renter_id_number" class="input" dir="ltr">
                </div>
                <div>
                    <label class="label">رقم رخصة القيادة</label>
                    <input type="text" wire:model="license_number" class="input" dir="ltr">
                </div>
                <div class="sm:col-span-2">
                    <label class="label">العنوان</label>
                    <input type="text" wire:model="renter_address" class="input">
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">البيانات للتوثيق فقط، ولا يُنشأ حساب للمستأجر. التأجير بدون سائق.</p>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">التأمين المالي</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label">مبلغ التأمين</label>
                    <input type="text" inputmode="decimal" wire:model="deposit_amount" class="input" dir="ltr" @disabled(! $canEditDeposit)>
                    @unless ($canEditDeposit) <p class="mt-1 text-xs text-slate-500">القيمة محددة للسيارة، وتعديلها يحتاج صلاحية الاعتماد.</p> @endunless
                    @error('deposit_amount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">المستلم الآن</label>
                    <input type="text" inputmode="decimal" wire:model="deposit_paid" class="input" dir="ltr">
                    @error('deposit_paid') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">طريقة الدفع</label>
                    <select wire:model="deposit_method" class="input">
                        @foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                    </select>
                    @error('deposit_method') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">التأمين التزام مسترد، ولا يُحتسب إيراداً أو ربحاً.</p>
        </div>

        <div class="card p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">الشروط</label>
                    <textarea wire:model="terms" rows="4" class="input" placeholder="شروط العقد (تظهر في النسخة المطبوعة)"></textarea>
                    @error('terms') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">ملاحظات</label>
                    <textarea wire:model="notes" rows="4" class="input"></textarea>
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
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('rentals.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">حفظ الحجز</span>
                <span wire:loading wire:target="save">جارٍ الحفظ...</span>
            </button>
        </div>
    </form>
</div>
