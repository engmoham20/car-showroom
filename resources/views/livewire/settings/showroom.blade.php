<div class="mx-auto max-w-2xl">
    <h1 class="mb-6 text-xl font-bold">إعدادات المعرض</h1>

    <form wire:submit="save" class="card space-y-4 p-6">
        <p class="text-sm text-slate-500">تظهر هذه البيانات في الفواتير والتقارير.</p>

        <div>
            <label class="label">اسم المعرض</label>
            <input type="text" wire:model="name" class="input">
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">العنوان</label>
            <input type="text" wire:model="address" class="input">
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label">رقم الهاتف</label>
                <input type="text" wire:model="phone" class="input" dir="ltr">
            </div>
            <div>
                <label class="label">البريد الإلكتروني</label>
                <input type="email" wire:model="email" class="input" dir="ltr">
                @error('email') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div>
            <label class="label">الرقم الضريبي (إن وجد)</label>
            <input type="text" wire:model="tax_number" class="input" dir="ltr">
        </div>
        <div>
            <label class="label">ملاحظة أسفل الفاتورة</label>
            <textarea wire:model="invoice_note" rows="2" class="input"></textarea>
        </div>
        <div>
            <label class="label">الشعار</label>
            @if ($logoUrl) <img src="{{ $logoUrl }}" alt="" class="mb-2 h-16 w-16 object-contain"> @endif
            <input type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">
            @error('logo') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        @can('settings.manage')
            <div class="flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="logo,save">حفظ</button>
            </div>
        @endcan
    </form>
</div>
