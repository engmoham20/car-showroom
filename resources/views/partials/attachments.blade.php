{{-- يتطلب: $attachments (مجموعة)، ومكوّن Livewire يستخدم HandlesAttachments، و$canAttach --}}
<div class="card p-5">
    <h2 class="mb-3 font-semibold">المرفقات</h2>
    @forelse ($attachments as $a)
        <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm dark:border-slate-700" wire:key="att-{{ $a->id }}">
            <div><a href="{{ route('attachments.download', $a->id) }}" class="font-medium text-brand-600 hover:underline">{{ $a->title }}</a>
                <div class="text-xs text-slate-500">{{ $a->original_name }} · {{ $a->uploader?->name }} · {{ $a->created_at->format('Y-m-d') }}</div></div>
            @if ($canAttach) <button type="button" wire:click="deleteAttachment({{ $a->id }})" wire:confirm="حذف المرفق؟" class="btn-danger btn-sm">حذف</button> @endif
        </div>
    @empty
        <p class="text-sm text-slate-500">لا توجد مرفقات.</p>
    @endforelse
    @if ($canAttach)
        <form wire:submit="uploadAttachment" class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-700">
            <input type="text" wire:model="attachTitle" class="input" placeholder="عنوان المرفق (فاتورة، إيصال...)">@error('attachTitle') <p class="field-error">{{ $message }}</p> @enderror
            <input type="file" wire:model="attachFile" class="block w-full text-sm">@error('attachFile') <p class="field-error">{{ $message }}</p> @enderror
            <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="attachFile,uploadAttachment">رفع</button>
        </form>
    @endif
</div>
