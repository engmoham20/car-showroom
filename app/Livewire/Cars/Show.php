<?php

namespace App\Livewire\Cars;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\CarDocument;
use App\Models\CarImage;
use App\Services\ActivityLogger;
use App\Services\CarImageThumbnailService;
use App\Services\CarService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('تفاصيل السيارة')]
class Show extends Component
{
    use AuthorizesPermissions;
    use WithFileUploads;

    public const MAX_IMAGES = 12;

    public int $carId;

    /** @var array<int, mixed> */
    public array $newImages = [];

    public string $docTitle = '';

    public $newDoc = null;

    public function mount(int $carId): void
    {
        $this->ensureCan('cars.view');
        $this->carId = Car::withTrashed()->findOrFail($carId)->id;
    }

    private function car(): Car
    {
        return Car::withTrashed()->findOrFail($this->carId);
    }

    public function uploadImages(): void
    {
        $this->ensureCan('cars.edit');
        $car = $this->car();
        abort_if($car->trashed(), 403);

        $this->validate([
            'newImages' => ['required', 'array', 'max:'.self::MAX_IMAGES],
            'newImages.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'newImages.required' => 'اختر صورة واحدة على الأقل.',
            'newImages.*.image' => 'الملف يجب أن يكون صورة.',
            'newImages.*.mimes' => 'الصيغ المسموحة: JPG, PNG, WEBP.',
            'newImages.*.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
        ]);

        if ($car->images()->count() + count($this->newImages) > self::MAX_IMAGES) {
            $this->addError('newImages', 'الحد الأقصى '.self::MAX_IMAGES.' صورة لكل سيارة.');

            return;
        }

        DB::transaction(function () use ($car) {
            $order = (int) $car->images()->max('sort_order');
            $hasPrimary = $car->images()->where('is_primary', true)->exists();

            foreach ($this->newImages as $file) {
                $path = $file->store('cars/'.$car->id, 'public');
                $order++;
                CarImage::create([
                    'car_id' => $car->id,
                    'path' => $path,
                    'is_primary' => ! $hasPrimary,
                    'sort_order' => $order,
                ]);
                $hasPrimary = true;
            }

            ActivityLogger::log('upload_images', 'cars', $car, 'رفع صور للسيارة '.$car->internal_number);
        });

        $this->reset('newImages');
        $this->dispatch('notify', type: 'success', message: 'تم رفع الصور');
    }

    public function setPrimary(int $imageId): void
    {
        $this->ensureCan('cars.edit');
        $car = $this->car();
        $image = $car->images()->findOrFail($imageId);

        DB::transaction(function () use ($car, $image) {
            $car->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });
    }

    public function moveImage(int $imageId, string $direction): void
    {
        $this->ensureCan('cars.edit');
        $images = $this->car()->images()->get()->values();
        $index = $images->search(fn ($i) => $i->id === $imageId);
        if ($index === false) {
            return;
        }

        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($images[$swap])) {
            return;
        }

        DB::transaction(function () use ($images, $index, $swap) {
            // نعيد ترقيم الصور بالكامل لتفادي تساوي قيم الترتيب.
            $order = $images->pluck('id')->all();
            [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
            foreach ($order as $position => $id) {
                CarImage::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function deleteImage(int $imageId): void
    {
        $this->ensureCan('cars.edit');
        $car = $this->car();
        $image = $car->images()->findOrFail($imageId);
        $wasPrimary = $image->is_primary;

        DB::transaction(function () use ($car, $image, $wasPrimary) {
            Storage::disk('public')->delete([
                $image->path,
                app(CarImageThumbnailService::class)->thumbnailPath($image->path),
            ]);
            $image->delete();

            if ($wasPrimary) {
                $car->images()->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function uploadDocument(): void
    {
        $this->ensureCan('cars.edit');
        $car = $this->car();
        abort_if($car->trashed(), 403);

        $this->validate([
            'docTitle' => ['required', 'string', 'max:100'],
            'newDoc' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:8192'],
        ], [
            'newDoc.required' => 'اختر ملفاً.',
            'newDoc.mimes' => 'الصيغ المسموحة: PDF, JPG, PNG, DOC, DOCX.',
            'newDoc.max' => 'حجم الملف يجب ألا يتجاوز 8 ميغابايت.',
        ], ['docTitle' => 'عنوان المستند']);

        $file = $this->newDoc;

        DB::transaction(function () use ($car, $file) {
            $path = $file->store('car-documents/'.$car->id, 'local');
            CarDocument::create([
                'car_id' => $car->id,
                'title' => trim($this->docTitle),
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => auth()->id(),
            ]);
            ActivityLogger::log('upload_document', 'cars', $car, 'إرفاق مستند «'.trim($this->docTitle).'» للسيارة '.$car->internal_number);
        });

        $this->reset(['docTitle', 'newDoc']);
        $this->dispatch('notify', type: 'success', message: 'تم رفع المستند');
    }

    public function deleteDocument(int $docId): void
    {
        $this->ensureCan('cars.edit');
        $car = $this->car();
        $doc = $car->documents()->findOrFail($docId);

        DB::transaction(function () use ($car, $doc) {
            Storage::disk('local')->delete($doc->path);
            $title = $doc->title;
            $doc->delete();
            ActivityLogger::log('delete_document', 'cars', $car, "حذف المستند «{$title}» من السيارة {$car->internal_number}");
        });
    }

    public function archive(CarService $service): void
    {
        $this->ensureCan('cars.delete');

        try {
            $service->archive(auth()->user(), $this->car());
            $this->dispatch('notify', type: 'success', message: 'تمت أرشفة السيارة');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function restore(CarService $service): void
    {
        $this->ensureCan('cars.delete');
        $service->restore(auth()->user(), $this->car());
        $this->dispatch('notify', type: 'success', message: 'تمت استعادة السيارة');
    }

    public function render()
    {
        $car = $this->car()->load(['brand', 'carModel', 'creator', 'images', 'documents.uploader', 'purchaseEntry']);

        $sales = $car->sales()->with('employee')->get();

        $logs = ActivityLog::with('user')
            ->where('subject_type', $car->getMorphClass())
            ->where('subject_id', $car->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('livewire.cars.show', [
            'car' => $car,
            'logs' => $logs,
            'sales' => $sales,
            'maintenance' => $car->maintenanceRecords()->limit(10)->get(),
            'rentals' => $car->rentals()->with('employee')->limit(10)->get(),
            'costEditable' => app(CarService::class)->costEditable($car),
            'maxImages' => self::MAX_IMAGES,
        ]);
    }
}
