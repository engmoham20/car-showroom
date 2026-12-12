<div class="w-full max-w-md">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-900 text-2xl font-bold text-white">م</div>
        <h1 class="text-xl font-bold text-brand-900 dark:text-white">نظام إدارة معرض السيارات</h1>
        <p class="mt-1 text-sm text-slate-500">سجّل الدخول للمتابعة</p>
    </div>

    <form wire:submit="authenticate" class="card space-y-4 p-6" x-data="{ show: false }">
        <div>
            <label for="login" class="label">اسم المستخدم أو البريد الإلكتروني</label>
            <input id="login" type="text" wire:model="login" class="input" autocomplete="username" autofocus>
            @error('login') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="label">كلمة المرور</label>
            <div class="relative">
                <input id="password" :type="show ? 'text' : 'password'" wire:model="password" class="input pe-16" autocomplete="current-password">
                <button type="button" x-on:click="show = ! show" class="absolute inset-y-0 end-0 px-3 text-xs text-slate-500" x-text="show ? 'إخفاء' : 'إظهار'"></button>
            </div>
            @error('password') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model="remember" class="rounded border-slate-300">
            <span>تذكر تسجيل الدخول</span>
        </label>

        <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled" wire:target="authenticate">
            <span wire:loading.remove wire:target="authenticate">تسجيل الدخول</span>
            <span wire:loading wire:target="authenticate">جارٍ التحقق...</span>
        </button>
    </form>
</div>
