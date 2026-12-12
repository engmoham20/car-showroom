<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** مرفقات خاصة (غير عامة) للمصروفات والمشتريات والصيانة. */
class AttachmentService
{
    public function store(User $actor, Model $owner, UploadedFile $file, string $title): Attachment
    {
        $path = $file->store('attachments/'.strtolower(class_basename($owner)).'/'.$owner->getKey(), 'local');

        $attachment = Attachment::create([
            'attachable_type' => $owner->getMorphClass(),
            'attachable_id' => $owner->getKey(),
            'title' => trim($title),
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $actor->id,
        ]);

        ActivityLogger::log('attach', strtolower(class_basename($owner)).'s', $owner, 'إرفاق مستند «'.$attachment->title.'»', null, null, $actor->id);

        return $attachment;
    }

    public function delete(User $actor, Attachment $attachment): void
    {
        Storage::disk('local')->delete($attachment->path);
        $title = $attachment->title;
        $attachment->delete();
        ActivityLogger::log('detach', 'attachments', null, "حذف المرفق «{$title}»", null, null, $actor->id);
    }
}
