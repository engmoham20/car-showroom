<?php

namespace App\Livewire\Concerns;

use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Database\Eloquent\Model;
use Livewire\WithFileUploads;

trait HandlesAttachments
{
    use WithFileUploads;

    public string $attachTitle = '';

    public $attachFile = null;

    abstract protected function attachable(): Model;

    abstract protected function attachPermission(): string;

    public function uploadAttachment(AttachmentService $service): void
    {
        $this->ensureCan($this->attachPermission());

        $this->validate([
            'attachTitle' => ['required', 'string', 'max:100'],
            'attachFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:8192'],
        ], ['attachFile.mimes' => 'الصيغ المسموحة: PDF, صور, Word, Excel.', 'attachFile.max' => 'حجم الملف يجب ألا يتجاوز 8 ميغابايت.'], ['attachTitle' => 'عنوان المرفق', 'attachFile' => 'الملف']);

        $service->store(auth()->user(), $this->attachable(), $this->attachFile, $this->attachTitle);
        $this->reset(['attachTitle', 'attachFile']);
        $this->dispatch('notify', type: 'success', message: 'تم رفع المرفق');
    }

    public function deleteAttachment(int $id, AttachmentService $service): void
    {
        $this->ensureCan($this->attachPermission());
        $owner = $this->attachable();
        $attachment = Attachment::where('attachable_type', $owner->getMorphClass())->where('attachable_id', $owner->getKey())->findOrFail($id);
        $service->delete(auth()->user(), $attachment);
    }
}
