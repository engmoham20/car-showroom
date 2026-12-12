<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <a href="{{ $employeeId ? route('employees.show', $employeeId) : route('employees.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        @error('form') <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">البيانات الشخصية</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <label class="label">الاسم الكامل</label>
                    <input type="text" wire:model="full_name" class="input">
                    @error('full_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">الصورة الشخصية</label>
                    @if ($photoUrl) <img src="{{ $photoUrl }}" alt="" class="mb-1 h-12 w-12 rounded-full object-cover"> @endif
                    <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs">
                    @error('photo') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div><label class="label">الجنس</label>
                    <select wire:model="gender" class="input"><option value="">—</option>@foreach ($genders as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                <div><label class="label">تاريخ الميلاد</label><input type="date" wire:model="birth_date" class="input">@error('birth_date') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">الحالة الاجتماعية</label>
                    <select wire:model="marital_status" class="input"><option value="">—</option>@foreach ($marital as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                <div><label class="label">رقم الهاتف</label><input type="text" wire:model="phone" class="input" dir="ltr"></div>
                <div><label class="label">هاتف إضافي</label><input type="text" wire:model="phone2" class="input" dir="ltr"></div>
                <div><label class="label">البريد الإلكتروني</label><input type="email" wire:model="email" class="input" dir="ltr">@error('email') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">رقم الهوية</label><input type="text" wire:model="national_id" class="input" dir="ltr"></div>
                <div class="sm:col-span-2"><label class="label">العنوان</label><input type="text" wire:model="address" class="input"></div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold">البيانات الوظيفية</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div><label class="label">المسمى الوظيفي</label>
                    <select wire:model="job_title_id" class="input"><option value="">—</option>@foreach ($titles as $t) <option value="{{ $t->id }}">{{ $t->name }}</option> @endforeach</select></div>
                <div><label class="label">القسم</label>
                    <select wire:model="department_id" class="input"><option value="">—</option>@foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach</select></div>
                <div><label class="label">تاريخ التعيين</label><input type="date" wire:model="hire_date" class="input"></div>
                <div><label class="label">نوع التوظيف</label>
                    <select wire:model="employment_type" class="input">@foreach ($types as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                <div><label class="label">الحالة</label>
                    <select wire:model="status" class="input">@foreach ($statuses as $v => $l) <option value="{{ $v }}" @disabled($v === 'terminated' && ! $employeeId)>{{ $l }}</option> @endforeach</select>
                    @error('status') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label class="label">حساب المستخدم (اختياري)</label>
                    <select wire:model="user_id" class="input"><option value="">بدون حساب</option>@foreach ($users as $u) <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->username }})</option> @endforeach</select>
                    @error('user_id') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="sm:col-span-2 lg:col-span-3"><label class="label">ملاحظات</label><textarea wire:model="notes" rows="2" class="input"></textarea></div>
            </div>
        </div>

        @if ($canEditSalary)
            <div class="card p-5">
                <h2 class="mb-4 font-semibold">البيانات المالية</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div><label class="label">الراتب الأساسي</label><input type="text" inputmode="decimal" wire:model="base_salary" class="input" dir="ltr">@error('base_salary') <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div><label class="label">طريقة صرف الراتب</label>
                        <select wire:model="pay_method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select></div>
                    <div><label class="label">يوم الاستحقاق من الشهر</label><input type="text" inputmode="numeric" wire:model="pay_day" class="input" dir="ltr">@error('pay_day') <p class="field-error">{{ $message }}</p> @enderror</div>
                </div>
                <p class="mt-3 text-xs text-slate-500">البدلات تُضاف من ملف الموظف بعد حفظه.</p>
            </div>
        @endif

        <div class="flex justify-end gap-2">
            <a href="{{ $employeeId ? route('employees.show', $employeeId) : route('employees.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save,photo">حفظ</button>
        </div>
    </form>
</div>
