<div>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">{{ $car->displayName() }}</h1>
            <p class="text-sm text-slate-500" dir="ltr">{{ $car->internal_number }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <span class="badge {{ $car->status->badge() }} self-center">{{ $car->status->label() }}</span>
            @if ($car->trashed()) <span class="badge self-center bg-slate-200 text-slate-600">مؤرشفة</span> @endif
            @can('sales.create')
                @if ($car->status === \App\Enums\CarStatus::Available && $car->is_for_sale && ! $car->trashed())
                    <a href="{{ route('sales.create', ['carId' => $car->id]) }}" class="btn-primary btn-sm">بيع السيارة</a>
                @endif
            @endcan
            @can('maintenance.create')
                @if (! $car->trashed() && ! in_array($car->status->value, ['sold', 'rented']))
                    <a href="{{ route('maintenance.new', $car->id) }}" class="btn-secondary btn-sm">تسجيل صيانة</a>
                @endif
            @endcan
            @can('rentals.create')
                @if ($car->is_for_rent && ! $car->trashed() && ! in_array($car->status->value, ['sold', 'maintenance']))
                    <a href="{{ route('rentals.create', ['carId' => $car->id]) }}" class="btn-secondary btn-sm">إنشاء طلب تأجير</a>
                @endif
            @endcan
            @can('cars.print')
                <a href="{{ route('cars.print', $car->id) }}" target="_blank" class="btn-secondary btn-sm">طباعة البطاقة</a>
            @endcan
            @can('cars.edit')
                @unless ($car->trashed())
                    <a href="{{ route('cars.edit', $car->id) }}" class="btn-secondary btn-sm">تعديل</a>
                @endunless
            @endcan
            @can('cars.delete')
                @if ($car->trashed())
                    <button type="button" wire:click="restore" class="btn-secondary btn-sm">استعادة</button>
                @else
                    <button type="button" wire:click="archive" wire:confirm="أرشفة هذه السيارة؟" class="btn-danger btn-sm">أرشفة</button>
                @endif
            @endcan
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- معرض الصور --}}
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">الصور ({{ $car->images->count() }}/{{ $maxImages }})</h2>

                @if ($car->images->isEmpty())
                    <p class="py-6 text-center text-sm text-slate-500">لا توجد صور.</p>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($car->images as $image)
                            <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700" wire:key="img-{{ $image->id }}">
                                <img src="{{ $image->thumbnailUrl() }}" alt="{{ $car->displayName() }}" class="h-32 w-full object-cover" loading="lazy" decoding="async">
                                <div class="flex flex-wrap items-center justify-between gap-1 p-2 text-xs">
                                    @if ($image->is_primary)
                                        <span class="badge bg-green-100 text-green-700">رئيسية</span>
                                    @elseif (auth()->user()->can('cars.edit') && ! $car->trashed())
                                        <button type="button" wire:click="setPrimary({{ $image->id }})" class="text-brand-600">جعلها رئيسية</button>
                                    @endif
                                    @if (auth()->user()->can('cars.edit') && ! $car->trashed())
                                        <span class="flex gap-2">
                                            <button type="button" wire:click="moveImage({{ $image->id }}, 'up')" aria-label="تقديم">▲</button>
                                            <button type="button" wire:click="moveImage({{ $image->id }}, 'down')" aria-label="تأخير">▼</button>
                                            <button type="button" wire:click="deleteImage({{ $image->id }})" wire:confirm="حذف الصورة؟" class="text-red-600">حذف</button>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (auth()->user()->can('cars.edit') && ! $car->trashed())
                    <form wire:submit="uploadImages" class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-700">
                        <input type="file" wire:model="newImages" multiple accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">
                        <div wire:loading wire:target="newImages" class="text-xs text-slate-500">جارٍ التحميل...</div>
                        @error('newImages') <p class="field-error">{{ $message }}</p> @enderror
                        @error('newImages.*') <p class="field-error">{{ $message }}</p> @enderror
                        <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="newImages,uploadImages">رفع الصور</button>
                    </form>
                @endif
            </div>

            {{-- المواصفات --}}
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">المواصفات</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @php
                        $specs = [
                            'الماركة' => $car->brand?->name,
                            'الموديل' => $car->carModel?->name,
                            'سنة الصنع' => $car->year,
                            'اللون' => $car->color,
                            'رقم الهيكل' => $car->vin,
                            'رقم اللوحة' => $car->plate_number,
                            'نوع السيارة' => $car->body_type?->label(),
                            'الفئة' => $car->trim,
                            'بلد المنشأ' => $car->origin_country,
                            'نوع المحرك' => $car->engine_type,
                            'سعة المحرك' => $car->engine_capacity,
                            'الوقود' => $car->fuel_type?->label(),
                            'ناقل الحركة' => $car->transmission?->label(),
                            'الأسطوانات' => $car->cylinders,
                            'المقاعد' => $car->seats,
                            'الأبواب' => $car->doors,
                            'المسافة المقطوعة' => $car->mileage !== null ? number_format($car->mileage).' كم' : null,
                            'الحالة' => $car->condition?->label(),
                        ];
                    @endphp
                    @foreach ($specs as $label => $value)
                        <div class="flex justify-between border-b border-slate-100 py-1 dark:border-slate-700">
                            <dt class="text-slate-500">{{ $label }}</dt>
                            <dd class="font-medium" dir="auto">{{ $value ?? '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($car->description)
                    <p class="mt-4 whitespace-pre-line text-sm">{{ $car->description }}</p>
                @endif
                @if ($car->internal_notes)
                    <div class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                        <strong>ملاحظات داخلية:</strong>
                        <p class="whitespace-pre-line">{{ $car->internal_notes }}</p>
                    </div>
                @endif
            </div>

            {{-- المستندات --}}
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">المستندات</h2>
                @forelse ($car->documents as $doc)
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="doc-{{ $doc->id }}">
                        <div>
                            <a href="{{ route('cars.documents.download', $doc->id) }}" class="font-medium text-brand-600 hover:underline">{{ $doc->title }}</a>
                            <div class="text-xs text-slate-500">{{ $doc->original_name }} · {{ $doc->uploader?->name }} · {{ $doc->created_at->format('Y-m-d') }}</div>
                        </div>
                        @if (auth()->user()->can('cars.edit') && ! $car->trashed())
                            <button type="button" wire:click="deleteDocument({{ $doc->id }})" wire:confirm="حذف المستند؟" class="btn-danger btn-sm">حذف</button>
                        @endif
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">لا توجد مستندات.</p>
                @endforelse

                @if (auth()->user()->can('cars.edit') && ! $car->trashed())
                    <form wire:submit="uploadDocument" class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-700">
                        <input type="text" wire:model="docTitle" class="input" placeholder="عنوان المستند (مثل: استمارة، جمارك)">
                        @error('docTitle') <p class="field-error">{{ $message }}</p> @enderror
                        <input type="file" wire:model="newDoc" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block w-full text-sm">
                        @error('newDoc') <p class="field-error">{{ $message }}</p> @enderror
                        <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="newDoc,uploadDocument">رفع المستند</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="space-y-6">
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">التكلفة والأسعار</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">سعر الشراء</dt><dd>{{ \App\Support\Money::fmt($car->purchase_price) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">تكاليف إضافية</dt><dd>{{ \App\Support\Money::fmt($car->extra_costs) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">تجهيز وصيانة مرسملة</dt><dd>{{ \App\Support\Money::fmt($car->prep_costs) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-slate-700"><dt>إجمالي التكلفة</dt><dd>{{ \App\Support\Money::fmt($car->purchase_price + $car->extra_costs + $car->prep_costs) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">سعر البيع</dt><dd>{{ $car->is_for_sale ? \App\Support\Money::fmt($car->sale_price) : 'غير معروضة' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">تأجير يومي</dt><dd>{{ $car->is_for_rent ? \App\Support\Money::fmt($car->rent_daily) : 'غير متاحة' }}</dd></div>
                    @if ($car->is_for_rent)
                        <div class="flex justify-between"><dt class="text-slate-500">تأجير أسبوعي</dt><dd>{{ \App\Support\Money::fmt($car->rent_weekly) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">تأجير شهري</dt><dd>{{ \App\Support\Money::fmt($car->rent_monthly) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">التأمين</dt><dd>{{ \App\Support\Money::fmt($car->rent_deposit) }}</dd></div>
                    @endif
                </dl>
                <div class="mt-4 space-y-1 border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-700">
                    <div>تاريخ الشراء: {{ $car->purchase_date?->format('Y-m-d') ?? '—' }}</div>
                    <div>المورد: {{ $car->supplier_name ?? '—' }}</div>
                    <div>
                        قيد الشراء:
                        @if ($car->purchaseEntry)
                            <span dir="ltr">{{ $car->purchaseEntry->entry_number }}</span>
                            ({{ $car->purchaseEntry->status === 'posted' ? 'مرحّل' : 'معكوس' }})
                        @else
                            لا يوجد
                        @endif
                    </div>
                    <div>أضافها: {{ $car->creator?->name }} · {{ $car->created_at->format('Y-m-d') }}</div>
                </div>
            </div>

            @can('sales.view')
                <div class="card p-5">
                    <h2 class="mb-3 font-semibold">سجل عمليات البيع</h2>
                    @forelse ($sales as $s)
                        <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="sale-{{ $s->id }}">
                            <a href="{{ route('sales.show', $s->id) }}" class="font-medium text-brand-600 hover:underline" dir="ltr">{{ $s->invoice_number }}</a>
                            <span class="text-xs text-slate-500">· {{ $s->buyer_name }} · {{ $s->status === 'completed' ? 'سارية' : 'ملغاة' }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">لم تُبع بعد.</p>
                    @endforelse
                </div>
            @endcan

            @can('maintenance.view')
                <div class="card p-5">
                    <h2 class="mb-3 font-semibold">سجل الصيانة</h2>
                    @forelse ($maintenance as $m)
                        <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="mnt-{{ $m->id }}">
                            <a href="{{ route('maintenance.show', $m->id) }}" class="font-medium text-brand-600 hover:underline" dir="ltr">{{ $m->record_number }}</a>
                            <span class="text-xs text-slate-500">· {{ $m->maintenance_date->format('Y-m-d') }} · {{ ['open' => 'مفتوح', 'completed' => 'منجز '.\App\Support\Money::fmt($m->cost), 'cancelled' => 'ملغى'][$m->status] ?? $m->status }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">لا توجد سجلات صيانة.</p>
                    @endforelse
                </div>
            @endcan

            @can('rentals.view')
                <div class="card p-5">
                    <h2 class="mb-3 font-semibold">سجل التأجير</h2>
                    @forelse ($rentals as $r)
                        <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="rent-{{ $r->id }}">
                            <a href="{{ route('rentals.show', $r->id) }}" class="font-medium text-brand-600 hover:underline" dir="ltr">{{ $r->contract_number }}</a>
                            <span class="text-xs text-slate-500">· {{ $r->renter_name }} · {{ $r->start_at->format('Y-m-d') }} → {{ $r->end_at->format('Y-m-d') }} · {{ ['reserved' => 'محجوز', 'active' => 'نشط', 'completed' => 'منتهي', 'cancelled' => 'ملغى'][$r->status] ?? $r->status }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">لا توجد عقود تأجير.</p>
                    @endforelse
                </div>
            @endcan

            <div class="card p-5">
                <h2 class="mb-3 font-semibold">سجل التعديلات</h2>
                @forelse ($logs as $log)
                    <div class="border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="log-{{ $log->id }}">
                        <div>{{ $log->description ?? $log->action }}</div>
                        <div class="text-xs text-slate-500">{{ $log->user?->name ?? '—' }} · {{ $log->created_at->format('Y-m-d H:i') }}</div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">لا توجد سجلات.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
