<div class="mx-auto max-w-4xl">
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-bold">{{ $title }}</h1>
        <a href="{{ route('roles.index') }}" class="btn-secondary btn-sm">رجوع</a>
    </div>

    <form wire:submit="save" class="space-y-4">
        <div class="card p-6">
            <label class="label" for="name">اسم الدور</label>
            <input id="name" type="text" wire:model="name" class="input max-w-md">
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($modules as $key => $module)
                <div class="card p-4" wire:key="module-{{ $key }}">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="font-semibold">{{ $module['label'] }}</h2>
                        <button type="button" wire:click="toggleModule('{{ $key }}')" class="text-xs text-brand-600 hover:underline">تحديد/إلغاء الكل</button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($module['items'] as $permission => $label)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" wire:model="selected" value="{{ $permission }}" class="rounded border-slate-300">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('roles.index') }}" class="btn-secondary">إلغاء</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">حفظ</span>
                <span wire:loading wire:target="save">جارٍ الحفظ...</span>
            </button>
        </div>
    </form>
</div>
