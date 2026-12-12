<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Expense;
use App\Models\MaintenanceRecord;
use App\Models\Purchase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __invoke(int $attachmentId): StreamedResponse
    {
        $attachment = Attachment::findOrFail($attachmentId);
        $user = auth()->user();

        $allowed = match ($attachment->attachable_type) {
            Expense::class => $user->can('expenses.view') && Expense::visibleTo($user)->whereKey($attachment->attachable_id)->exists(),
            Purchase::class => $user->can('purchases.view'),
            MaintenanceRecord::class => $user->can('maintenance.view'),
            default => false,
        };
        abort_unless($allowed, 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }
}
