<div class="mx-auto max-w-2xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <a href="{{ route('users.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="card space-y-4 p-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="name">الاسم الكامل</label>
                <input id="name" type="text" wire:model="name" class="input">
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="username">اسم المستخدم</label>
                <input id="username" type="text" wire:model="username" class="input" dir="ltr" autocomplete="off">
                @error('username') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label class="label" for="email">البريد الإلكتروني (اختياري)</label>
            <input id="email" type="email" wire:model="email" class="input" dir="ltr" autocomplete="off">
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="password">كلمة المرور @if ($userId) <span class="text-xs text-slate-400">(اتركها فارغة بدون تغيير)</span> @endif</label>
                <input id="password" type="password" wire:model="password" class="input" autocomplete="new-password">
                @error('password') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password_confirmation">تأكيد كلمة المرور</label>
                <input id="password_confirmation" type="password" wire:model="password_confirmation" class="input" autocomplete="new-password">
            </div>
        </div>

        <div>
            <label class="label" for="role">الدور</label>
            <select id="role" wire:model="role" class="input">
                <option value="">اختر الدور</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->name }}">{{ \App\Support\PermissionRegistry::roleLabel($r->name) }}</option>
                @endforeach
            </select>
            @error('role') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300">
            <span>الحساب فعّال</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4 dark:border-slate-700">
            <a href="{{ route('users.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">حفظ</span>
                <span wire:loading wire:target="save">جارٍ الحفظ...</span>
            </button>
        </div>
    </form>
</div>
