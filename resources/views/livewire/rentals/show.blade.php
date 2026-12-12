<div>
    @php
        $isReserved = $contract->status === 'reserved';
        $isActive = $contract->status === 'active';
        $isCompleted = $contract->status === 'completed';
        $isCancelled = $contract->status === 'cancelled';
        $due = max($contract->balanceDueMinor(), 0) / 100;
        $held = $contract->depositHeldMinor() / 100;
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold">عقد تأجير <span dir="ltr">{{ $contract->contract_number }}</span></h1>
            <p class="text-sm text-slate-500">{{ $contract->employee?->name }} · أُنشئ {{ $contract->created_at->format('Y-m-d') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($isReserved) <span class="badge bg-amber-100 text-amber-700">محجوز</span>
            @elseif ($isActive) <span class="badge {{ $contract->isOverdue() ? 'bg-red-100 text-red-700' : 'bg-blue-100 text-blue-700' }}">{{ $contract->isOverdue() ? 'متأخر' : 'نشط' }}</span>
            @elseif ($isCompleted) <span class="badge bg-green-100 text-green-700">منتهي</span>
            @else <span class="badge bg-slate-200 text-slate-600">ملغى</span> @endif

            @can('rentals.print')
                <a href="{{ route('rentals.contract', $contract->id) }}" target="_blank" class="btn-secondary btn-sm">طباعة العقد</a>
            @endcan
            @can('rentals.edit')
                @if ($isReserved || $isActive)
                    <button type="button" wire:click="openPanel('edit')" class="btn-secondary btn-sm">تعديل البيانات</button>
                @endif
            @endcan
            <a href="{{ route('rentals.index') }}" class="btn-secondary btn-sm">رجوع</a>
        </div>
    </div>

    {{-- أزرار العمليات --}}
    @can('rentals.create')
        <div class="mb-4 flex flex-wrap gap-2">
            @if ($isReserved)
                <button type="button" wire:click="openPanel('handover')" class="btn-primary btn-sm">تسليم السيارة</button>
                @if ($contract->depositRemainingMinor() > 0)
                    <button type="button" wire:click="openPanel('deposit')" class="btn-secondary btn-sm">استلام تأمين</button>
                @endif
            @endif
            @if ($isActive)
                <button type="button" wire:click="openPanel('return')" class="btn-primary btn-sm">استلام السيارة وإغلاق العقد</button>
                <button type="button" wire:click="openPanel('charge')" class="btn-secondary btn-sm">رسوم إضافية</button>
                @if ($contract->depositRemainingMinor() > 0)
                    <button type="button" wire:click="openPanel('deposit')" class="btn-secondary btn-sm">استلام تأمين</button>
                @endif
            @endif
            @if (($isActive || $isCompleted) && $contract->balanceDueMinor() > 0)
                <button type="button" wire:click="openPanel('payment')" class="btn-secondary btn-sm">تسجيل دفعة</button>
            @endif
            @if (($isCompleted || $isCancelled) && $contract->depositHeldMinor() > 0)
                <button type="button" wire:click="openPanel('refund')" class="btn-secondary btn-sm">استرداد التأمين</button>
            @endif
        </div>
    @endcan
    @can('rentals.delete')
        @if ($isReserved)
            <div class="mb-4"><button type="button" wire:click="openPanel('cancel')" class="btn-danger btn-sm">إلغاء الحجز</button></div>
        @endif
    @endcan

    {{-- اللوحات --}}
    @if ($panel === 'handover')
        <form wire:submit="handover" wire:confirm="تأكيد تسليم السيارة؟ سيُثبت إيراد الإيجار." class="card mb-6 space-y-3 p-5">
            <h2 class="font-semibold">تسليم السيارة (فحص الاستلام)</h2>
            @if ($contract->depositRemainingMinor() > 0)
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">التأمين غير مكتمل. التسليم يحتاج صلاحية الاعتماد أو استلام التأمين أولاً.</p>
            @endif
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="label">قراءة العداد (كم)</label>
                    <input type="text" inputmode="numeric" wire:model="odometer" class="input" dir="ltr">
                    @error('odometer') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">مستوى الوقود</label>
                    <select wire:model="fuel" class="input">@foreach ($fuels as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                </div>
                <div class="sm:col-span-3"><label class="label">حالة السيارة</label><textarea wire:model="condition_notes" rows="2" class="input"></textarea></div>
                <div class="sm:col-span-3"><label class="label">أضرار موجودة قبل التسليم</label><textarea wire:model="damages" rows="2" class="input"></textarea></div>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">تأكيد التسليم</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    @if (in_array($panel, ['payment', 'deposit', 'refund']))
        <form wire:submit="{{ $panel === 'payment' ? 'addPayment' : ($panel === 'deposit' ? 'receiveDeposit' : 'refundDeposit') }}" class="card mb-6 space-y-3 p-5">
            <h2 class="font-semibold">{{ $panel === 'payment' ? 'تسجيل دفعة إيجار' : ($panel === 'deposit' ? 'استلام تأمين' : 'استرداد التأمين المحتجز') }}</h2>
            <div class="grid gap-3 sm:grid-cols-4">
                <div>
                    <input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr" placeholder="المبلغ">
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <select wire:model="method" class="input">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                <input type="date" wire:model="date" class="input">
                @if ($panel !== 'refund') <input type="text" wire:model="notes" class="input" placeholder="ملاحظات"> @endif
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    @if ($panel === 'charge')
        <form wire:submit="addCharge" class="card mb-6 space-y-3 p-5">
            <h2 class="font-semibold">رسوم إضافية</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <select wire:model="charge_type" class="input">@foreach ($chargeTypes as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                <div>
                    <input type="text" inputmode="decimal" wire:model="amount" class="input" dir="ltr" placeholder="المبلغ">
                    @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <input type="text" wire:model="charge_description" class="input" placeholder="الوصف">
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    @if ($panel === 'return')
        <form wire:submit="completeContract" wire:confirm="تأكيد استلام السيارة وإغلاق العقد؟" class="card mb-6 space-y-4 p-5">
            <h2 class="font-semibold">استلام السيارة وإغلاق العقد</h2>
            @if ($contract->isOverdue())
                <p class="rounded-lg bg-red-50 p-3 text-sm text-red-700">العقد متأخر. أضف غرامة التأخير إن لزم (سعر اليوم {{ \App\Support\Money::fmt($contract->daily_rate) }}).</p>
            @endif
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="label">قراءة العداد (كم)</label>
                    <input type="text" inputmode="numeric" wire:model="odometer" class="input" dir="ltr">
                    @error('odometer') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">مستوى الوقود</label>
                    <select wire:model="fuel" class="input">@foreach ($fuels as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                </div>
                <div class="sm:col-span-3"><label class="label">حالة السيارة عند الاستلام</label><textarea wire:model="condition_notes" rows="2" class="input"></textarea></div>
                <div class="sm:col-span-3"><label class="label">الأضرار</label><textarea wire:model="damages" rows="2" class="input"></textarea></div>
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-sm font-semibold">رسوم إضافية (اختياري)</h3>
                    <button type="button" wire:click="addReturnCharge" class="text-xs text-brand-600">إضافة سطر</button>
                </div>
                @foreach ($returnCharges as $i => $row)
                    <div class="mb-2 grid gap-2 sm:grid-cols-4" wire:key="rch-{{ $i }}">
                        <select wire:model="returnCharges.{{ $i }}.type" class="input">@foreach ($chargeTypes as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                        <div>
                            <input type="text" inputmode="decimal" wire:model="returnCharges.{{ $i }}.amount" class="input" dir="ltr" placeholder="المبلغ">
                            @error("returnCharges.$i.amount") <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <input type="text" wire:model="returnCharges.{{ $i }}.description" class="input" placeholder="الوصف">
                        <button type="button" wire:click="removeReturnCharge({{ $i }})" class="text-start text-sm text-red-600">حذف</button>
                    </div>
                @endforeach
            </div>

            @if ($contract->depositHeldMinor() > 0)
                <div class="rounded-lg bg-slate-50 p-4 text-sm dark:bg-slate-900/40">
                    <p class="mb-2">التأمين المحتجز: <strong>{{ \App\Support\Money::fmt($held) }}</strong></p>
                    <label class="mb-2 flex items-center gap-2"><input type="checkbox" wire:model="apply_deposit" class="rounded border-slate-300"><span>خصم المستحقات من التأمين أولاً</span></label>
                    <label class="mb-2 flex items-center gap-2"><input type="checkbox" wire:model="refund_deposit" class="rounded border-slate-300"><span>استرداد المتبقي من التأمين الآن</span></label>
                    <select wire:model="method" class="input max-w-xs">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
                </div>
            @endif

            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">إغلاق العقد</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    @if ($panel === 'cancel')
        <form wire:submit="cancelContract" wire:confirm="تأكيد إلغاء الحجز؟" class="card mb-6 space-y-3 border-red-300 p-5">
            <h2 class="font-semibold">إلغاء الحجز</h2>
            @if ($contract->depositHeldMinor() > 0)
                <p class="text-sm">سيُسترد التأمين المستلم ({{ \App\Support\Money::fmt($held) }}) بالطريقة المختارة.</p>
            @endif
            <input type="text" wire:model="reason" class="input" placeholder="سبب الإلغاء (مطلوب)">
            @error('reason') <p class="field-error">{{ $message }}</p> @enderror
            <select wire:model="method" class="input max-w-xs">@foreach ($methods as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach</select>
            <div class="flex gap-2"><button type="submit" class="btn-danger btn-sm">تأكيد الإلغاء</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">تراجع</button></div>
        </form>
    @endif

    @if ($panel === 'edit')
        <form wire:submit="saveInfo" class="card mb-6 space-y-3 p-5">
            <h2 class="font-semibold">تعديل بيانات العقد</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><input type="text" wire:model="renter_name" class="input" placeholder="الاسم">@error('renter_name') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><input type="text" wire:model="renter_phone" class="input" dir="ltr" placeholder="الهاتف">@error('renter_phone') <p class="field-error">{{ $message }}</p> @enderror</div>
                <input type="text" wire:model="renter_id_number" class="input" dir="ltr" placeholder="رقم الهوية">
                <input type="text" wire:model="license_number" class="input" dir="ltr" placeholder="رقم الرخصة">
                <input type="text" wire:model="renter_address" class="input sm:col-span-2" placeholder="العنوان">
                <textarea wire:model="terms" rows="3" class="input" placeholder="الشروط"></textarea>
                <textarea wire:model="notes" rows="3" class="input" placeholder="ملاحظات"></textarea>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm">حفظ</button><button type="button" wire:click="closePanel" class="btn-secondary btn-sm">إلغاء</button></div>
        </form>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">السيارة والفترة</h2>
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <a href="{{ route('cars.show', $contract->car->id) }}" class="font-semibold text-brand-600 hover:underline">{{ $contract->car->displayName() }}</a>
                        <div class="text-slate-500" dir="ltr">{{ $contract->car->internal_number }}</div>
                        <div dir="ltr" class="text-start">VIN: {{ $contract->car->vin ?? '—' }}</div>
                    </div>
                    <div>
                        <div>من: <strong>{{ $contract->start_at->format('Y-m-d H:i') }}</strong></div>
                        <div>إلى: <strong>{{ $contract->end_at->format('Y-m-d H:i') }}</strong></div>
                        <div>المدة: {{ $contract->days }} يوم · سعر اليوم {{ \App\Support\Money::fmt($contract->daily_rate) }}</div>
                        @if ($contract->returned_at) <div>أُعيدت: {{ $contract->returned_at->format('Y-m-d H:i') }}</div> @endif
                    </div>
                </div>
            </div>

            <div class="card p-5">
                <h2 class="mb-3 font-semibold">المستأجر</h2>
                <dl class="grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">الاسم</dt><dd class="font-medium">{{ $contract->renter_name }}</dd></div>
                    <div><dt class="text-slate-500">الهاتف</dt><dd class="font-medium" dir="ltr">{{ $contract->renter_phone }}</dd></div>
                    <div><dt class="text-slate-500">الهوية</dt><dd class="font-medium" dir="ltr">{{ $contract->renter_id_number ?? '—' }}</dd></div>
                    <div><dt class="text-slate-500">الرخصة</dt><dd class="font-medium" dir="ltr">{{ $contract->license_number ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-500">العنوان</dt><dd class="font-medium">{{ $contract->renter_address ?? '—' }}</dd></div>
                </dl>
                @if ($contract->terms) <p class="mt-3 whitespace-pre-line text-sm">{{ $contract->terms }}</p> @endif
                @if ($contract->notes) <p class="mt-3 whitespace-pre-line rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $contract->notes }}</p> @endif
            </div>

            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-3 font-semibold dark:border-slate-700">الحركات المالية</div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                        <thead class="bg-slate-50 dark:bg-slate-900/40"><tr><th class="th">التاريخ</th><th class="th">النوع</th><th class="th">المبلغ</th><th class="th">الطريقة</th><th class="th">المستخدم</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @php $kinds = ['rent' => 'دفعة إيجار', 'deposit' => 'استلام تأمين', 'deposit_refund' => 'استرداد تأمين', 'deposit_applied' => 'خصم من التأمين']; @endphp
                            @forelse ($contract->payments as $p)
                                <tr wire:key="rp-{{ $p->id }}">
                                    <td class="td">{{ $p->payment_date->format('Y-m-d') }}</td>
                                    <td class="td">{{ $kinds[$p->kind] ?? $p->kind }}</td>
                                    <td class="td">{{ \App\Support\Money::fmt($p->amount) }}</td>
                                    <td class="td">{{ $p->method ? ($methods[$p->method] ?? $p->method) : '—' }}</td>
                                    <td class="td">{{ $p->user?->name }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">لا توجد حركات.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($contract->charges->isNotEmpty())
                <div class="card p-5">
                    <h2 class="mb-3 font-semibold">الرسوم الإضافية</h2>
                    @foreach ($contract->charges as $ch)
                        <div class="flex justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="ch-{{ $ch->id }}">
                            <span>{{ $chargeTypes[$ch->type] ?? $ch->type }} {{ $ch->description ? '— '.$ch->description : '' }}</span>
                            <strong>{{ \App\Support\Money::fmt($ch->amount) }}</strong>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($contract->inspections->isNotEmpty())
                <div class="card p-5">
                    <h2 class="mb-3 font-semibold">فحص الاستلام والتسليم</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ($contract->inspections as $in)
                            <div class="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700" wire:key="in-{{ $in->id }}">
                                <div class="mb-1 font-semibold">{{ $in->type === 'pickup' ? 'عند التسليم للمستأجر' : 'عند الاستلام من المستأجر' }}</div>
                                <div>العداد: <span dir="ltr">{{ number_format($in->odometer) }}</span> كم</div>
                                <div>الوقود: {{ $fuels[$in->fuel_level] ?? $in->fuel_level }}</div>
                                @if ($in->condition_notes) <div>الحالة: {{ $in->condition_notes }}</div> @endif
                                @if ($in->damages) <div class="text-red-700">الأضرار: {{ $in->damages }}</div> @endif
                                <div class="mt-1 text-xs text-slate-500">{{ $in->inspector?->name }} · {{ $in->inspected_at->format('Y-m-d H:i') }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="card p-5">
                <h2 class="mb-3 font-semibold">الملخص المالي</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">قيمة الإيجار</dt><dd>{{ \App\Support\Money::fmt($contract->subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">الخصم</dt><dd>{{ \App\Support\Money::fmt($contract->discount) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">رسوم إضافية</dt><dd>{{ \App\Support\Money::fmt($contract->charges_total) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-slate-700"><dt>الإجمالي</dt><dd>{{ \App\Support\Money::fmt($contract->total_amount + $contract->charges_total) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">المدفوع</dt><dd class="text-green-700">{{ \App\Support\Money::fmt($contract->paid_amount) }}</dd></div>
                    @if ($contract->deposit_applied > 0)
                        <div class="flex justify-between"><dt class="text-slate-500">مخصوم من التأمين</dt><dd>{{ \App\Support\Money::fmt($contract->deposit_applied) }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-slate-500">المتبقي على المستأجر</dt><dd class="text-red-700">{{ in_array($contract->status, ['active', 'completed']) ? \App\Support\Money::fmt($due) : '—' }}</dd></div>
                </dl>
            </div>

            <div class="card p-5">
                <h2 class="mb-3 font-semibold">التأمين (منفصل عن الإيراد)</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">المطلوب</dt><dd>{{ \App\Support\Money::fmt($contract->deposit_amount) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">المستلم</dt><dd>{{ \App\Support\Money::fmt($contract->deposit_received) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">المسترد</dt><dd>{{ \App\Support\Money::fmt($contract->deposit_refunded) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-slate-700"><dt>المحتجز حالياً</dt><dd>{{ \App\Support\Money::fmt($held) }}</dd></div>
                </dl>
                @if ($isCancelled)
                    <p class="mt-3 text-xs text-red-600">ملغى: {{ $contract->cancel_reason }} ({{ $contract->cancelled_at?->format('Y-m-d H:i') }})</p>
                @endif
            </div>
        </div>
    </div>
</div>
