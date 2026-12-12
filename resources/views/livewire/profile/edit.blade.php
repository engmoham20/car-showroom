<div class="mx-auto max-w-2xl space-y-6">
    <h1 class="text-xl font-bold">الملف الشخصي</h1>

    <form wire:submit="updateProfile" class="card space-y-4 p-6">
        <h2 class="font-semibold">البيانات الأساسية</h2>
        <div>
            <label class="label" for="name">الاسم</label>
            <input id="name" type="text" wire:model="name" class="input">
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="email">البريد الإلكتروني</label>
            <input id="email" type="email" wire:model="email" class="input" dir="ltr">
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex justify-end">
            <button type="submit" class="btn-primary">حفظ</button>
        </div>
    </form>

    <form wire:submit="updatePassword" class="card space-y-4 p-6">
        <h2 class="font-semibold">تغيير كلمة المرور</h2>
        <div>
            <label class="label" for="current_password">كلمة المرور الحالية</label>
            <input id="current_password" type="password" wire:model="current_password" class="input" autocomplete="current-password">
            @error('current_password') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="password">كلمة المرور الجديدة</label>
                <input id="password" type="password" wire:model="password" class="input" autocomplete="new-password">
                @error('password') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password_confirmation">تأكيد كلمة المرور</label>
                <input id="password_confirmation" type="password" wire:model="password_confirmation" class="input" autocomplete="new-password">
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="btn-primary">تغيير كلمة المرور</button>
        </div>
    </form>
</div>
