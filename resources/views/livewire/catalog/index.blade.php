<div>
    <h1 class="mb-6 text-xl font-bold">الماركات والموديلات</h1>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- الماركات --}}
        <div class="card p-5">
            <h2 class="mb-3 font-semibold">الماركات</h2>

            @if (auth()->user()->can('brands.create') || ($editingBrandId && auth()->user()->can('brands.edit')))
                <form wire:submit="saveBrand" class="mb-4 flex gap-2">
                    <div class="flex-1">
                        <input type="text" wire:model="brandName" class="input" placeholder="اسم الماركة">
                        @error('brandName') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn-primary">{{ $editingBrandId ? 'تحديث' : 'إضافة' }}</button>
                    @if ($editingBrandId)
                        <button type="button" wire:click="cancelBrand" class="btn-secondary">إلغاء</button>
                    @endif
                </form>
            @endif

            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse ($brands as $brand)
                    <li wire:key="brand-{{ $brand->id }}" class="flex items-center justify-between gap-2 py-2 {{ $selectedBrandId === $brand->id ? 'font-semibold text-brand-600' : '' }}">
                        <button type="button" wire:click="selectBrand({{ $brand->id }})" class="flex-1 text-start">
                            {{ $brand->name }} <span class="text-xs text-slate-400">({{ $brand->models_count }} موديل)</span>
                        </button>
                        <div class="flex gap-1">
                            @can('brands.edit')
                                <button type="button" wire:click="editBrand({{ $brand->id }})" class="btn-secondary btn-sm">تعديل</button>
                            @endcan
                            @can('brands.delete')
                                <button type="button" wire:click="deleteBrand({{ $brand->id }})" wire:confirm="حذف الماركة؟" class="btn-danger btn-sm">حذف</button>
                            @endcan
                        </div>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-slate-500">لا توجد ماركات بعد.</li>
                @endforelse
            </ul>
        </div>

        {{-- الموديلات --}}
        <div class="card p-5">
            <h2 class="mb-3 font-semibold">الموديلات {{ $selectedBrand ? '— '.$selectedBrand->name : '' }}</h2>

            @if (! $selectedBrand)
                <p class="py-6 text-center text-sm text-slate-500">اختر ماركة لعرض موديلاتها.</p>
            @else
                @if (auth()->user()->can('brands.create') || ($editingModelId && auth()->user()->can('brands.edit')))
                    <form wire:submit="saveModel" class="mb-4 flex gap-2">
                        <div class="flex-1">
                            <input type="text" wire:model="modelName" class="input" placeholder="اسم الموديل">
                            @error('modelName') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="btn-primary">{{ $editingModelId ? 'تحديث' : 'إضافة' }}</button>
                        @if ($editingModelId)
                            <button type="button" wire:click="cancelModel" class="btn-secondary">إلغاء</button>
                        @endif
                    </form>
                @endif

                <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse ($models as $model)
                        <li wire:key="model-{{ $model->id }}" class="flex items-center justify-between py-2">
                            <span>{{ $model->name }}</span>
                            <div class="flex gap-1">
                                @can('brands.edit')
                                    <button type="button" wire:click="editModel({{ $model->id }})" class="btn-secondary btn-sm">تعديل</button>
                                @endcan
                                @can('brands.delete')
                                    <button type="button" wire:click="deleteModel({{ $model->id }})" wire:confirm="حذف الموديل؟" class="btn-danger btn-sm">حذف</button>
                                @endcan
                            </div>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-slate-500">لا توجد موديلات لهذه الماركة.</li>
                    @endforelse
                </ul>
            @endif
        </div>
    </div>
</div>
