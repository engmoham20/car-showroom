<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold">السيارات</h1>
        <div class="flex gap-2">
            <div class="inline-flex overflow-hidden rounded-lg border border-slate-300 dark:border-slate-600">
                <button type="button" wire:click="setView('table')" class="px-3 py-2 text-xs {{ $mode === 'table' ? 'bg-brand-600 text-white' : 'bg-white dark:bg-slate-800' }}">جدول</button>
                <button type="button" wire:click="setView('grid')" class="px-3 py-2 text-xs {{ $mode === 'grid' ? 'bg-brand-600 text-white' : 'bg-white dark:bg-slate-800' }}">شبكة</button>
            </div>
            @can('cars.create')
                <a href="{{ route('cars.create') }}" class="btn-primary">إضافة سيارة</a>
            @endcan
        </div>
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.400ms="search" class="input lg:col-span-2" placeholder="بحث: الرقم الداخلي، الهيكل، اللوحة، الماركة، الموديل" aria-label="بحث السيارات">
        <select wire:model.live="status" class="input" aria-label="حالة السيارة">
            <option value="">كل الحالات</option>
            @foreach ($statuses as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
        </select>
        <select wire:model.live="brandId" class="input" aria-label="الماركة">
            <option value="">كل الماركات</option>
            @foreach ($brands as $b) <option value="{{ $b->id }}">{{ $b->name }}</option> @endforeach
        </select>
        <input type="number" wire:model.live.debounce.500ms="year" class="input" placeholder="سنة الصنع" aria-label="سنة الصنع">
        <select wire:model.live="condition" class="input" aria-label="الحالة الفنية">
            <option value="">جديدة/مستعملة</option>
            @foreach ($conditions as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
        </select>
        <select wire:model.live="offer" class="input" aria-label="نوع العرض">
            <option value="">كل أنواع العرض</option>
            <option value="sale">معروضة للبيع</option>
            <option value="rent">متاحة للتأجير</option>
        </select>
        <div class="flex gap-2">
            <input type="number" wire:model.live.debounce.500ms="priceFrom" class="input" placeholder="سعر من" aria-label="السعر من">
            <input type="number" wire:model.live.debounce.500ms="priceTo" class="input" placeholder="إلى" aria-label="السعر إلى">
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="archived" class="rounded border-slate-300">
            <span>المؤرشفة فقط</span>
        </label>
    </div>

    @if ($mode === 'grid')
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @forelse ($cars as $car)
                <div class="card overflow-hidden" wire:key="car-{{ $car->id }}">
                    <a href="{{ route('cars.show', $car->id) }}" aria-label="عرض {{ $car->displayName() }}">
                        @if ($car->coverThumbnailUrl())
                            <img src="{{ $car->coverThumbnailUrl() }}" alt="" class="h-40 w-full object-cover" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $loop->first ? 'high' : 'low' }}">
                        @else
                            <div class="flex h-40 items-center justify-center bg-slate-100 text-sm text-slate-400 dark:bg-slate-700">بدون صورة</div>
                        @endif
                    </a>
                    <div class="space-y-1 p-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold">{{ $car->displayName() }}</span>
                            <span class="badge {{ $car->status->badge() }}">{{ $car->status->label() }}</span>
                        </div>
                        <div class="text-xs text-slate-500" dir="ltr">{{ $car->internal_number }}</div>
                        <div>{{ $car->is_for_sale ? 'للبيع: '.\App\Support\Money::fmt($car->sale_price) : '' }}</div>
                        <div>{{ $car->is_for_rent ? 'يومي: '.\App\Support\Money::fmt($car->rent_daily) : '' }}</div>
                    </div>
                </div>
            @empty
                <p class="col-span-full py-10 text-center text-sm text-slate-500">لا توجد سيارات مطابقة.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $cars->links() }}</div>
    @else
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                    <thead class="bg-slate-50 dark:bg-slate-900/40">
                        <tr>
                            <th class="th">الصورة</th>
                            <th class="th">الرقم</th>
                            <th class="th">السيارة</th>
                            <th class="th">اللون</th>
                            <th class="th">VIN / اللوحة</th>
                            <th class="th">الشراء</th>
                            <th class="th">البيع</th>
                            <th class="th">التأجير/يوم</th>
                            <th class="th">الحالة</th>
                            <th class="th">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse ($cars as $car)
                            <tr wire:key="car-{{ $car->id }}">
                                <td class="td">
                                    @if ($car->coverThumbnailUrl())
                                        <img src="{{ $car->coverThumbnailUrl() }}" alt="" class="h-12 w-16 rounded object-cover" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" fetchpriority="{{ $loop->first ? 'high' : 'low' }}">
                                    @else
                                        <div class="h-12 w-16 rounded bg-slate-100 dark:bg-slate-700"></div>
                                    @endif
                                </td>
                                <td class="td" dir="ltr">{{ $car->internal_number }}</td>
                                <td class="td font-medium">{{ $car->displayName() }}</td>
                                <td class="td">{{ $car->color }}</td>
                                <td class="td text-xs" dir="ltr">{{ $car->vin }}<br>{{ $car->plate_number }}</td>
                                <td class="td">{{ \App\Support\Money::fmt($car->purchase_price + $car->extra_costs) }}</td>
                                <td class="td">{{ $car->is_for_sale ? \App\Support\Money::fmt($car->sale_price) : '—' }}</td>
                                <td class="td">{{ $car->is_for_rent ? \App\Support\Money::fmt($car->rent_daily) : '—' }}</td>
                                <td class="td"><span class="badge {{ $car->status->badge() }}">{{ $car->status->label() }}</span></td>
                                <td class="td">
                                    <div class="flex flex-wrap gap-1">
                                        <a href="{{ route('cars.show', $car->id) }}" class="btn-secondary btn-sm">عرض</a>
                                        @can('cars.edit')
                                            @unless ($car->trashed())
                                                <a href="{{ route('cars.edit', $car->id) }}" class="btn-secondary btn-sm">تعديل</a>
                                            @endunless
                                        @endcan
                                        @can('cars.delete')
                                            @if ($car->trashed())
                                                <button type="button" wire:click="restore({{ $car->id }})" class="btn-secondary btn-sm">استعادة</button>
                                            @else
                                                <button type="button" wire:click="archive({{ $car->id }})" wire:confirm="أرشفة هذه السيارة؟" class="btn-danger btn-sm">أرشفة</button>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-10 text-center text-sm text-slate-500">لا توجد سيارات مطابقة.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-700">{{ $cars->links() }}</div>
        </div>
    @endif
</div>
