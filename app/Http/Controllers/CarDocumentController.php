<?php

namespace App\Http\Controllers;

use App\Models\CarDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CarDocumentController extends Controller
{
    public function __invoke(int $documentId): StreamedResponse
    {
        $doc = CarDocument::findOrFail($documentId);
        abort_unless(Storage::disk('local')->exists($doc->path), 404);

        return Storage::disk('local')->download($doc->path, $doc->original_name);
    }
}
