<?php

namespace App\Livewire\Catalog;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Brand;
use App\Models\CarModel;
use App\Services\CatalogService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('الماركات والموديلات')]
class Index extends Component
{
    use AuthorizesPermissions;

    public string $brandName = '';

    public ?int $editingBrandId = null;

    public ?int $selectedBrandId = null;

    public string $modelName = '';

    public ?int $editingModelId = null;

    public function mount(): void
    {
        $this->ensureCan('brands.view');
    }

    public function selectBrand(int $id): void
    {
        $this->selectedBrandId = Brand::findOrFail($id)->id;
        $this->cancelModel();
    }

    public function editBrand(int $id): void
    {
        $this->ensureCan('brands.edit');
        $brand = Brand::findOrFail($id);
        $this->editingBrandId = $brand->id;
        $this->brandName = $brand->name;
        $this->resetValidation();
    }

    public function cancelBrand(): void
    {
        $this->reset(['brandName', 'editingBrandId']);
        $this->resetValidation();
    }

    public function saveBrand(CatalogService $service): void
    {
        $this->ensureCan($this->editingBrandId ? 'brands.edit' : 'brands.create');
        $this->brandName = trim($this->brandName);

        $this->validate([
            'brandName' => ['required', 'string', 'max:80', Rule::unique('brands', 'name')->ignore($this->editingBrandId)],
        ], [], ['brandName' => 'اسم الماركة']);

        $brand = $service->saveBrand(auth()->user(), $this->editingBrandId ? Brand::findOrFail($this->editingBrandId) : null, $this->brandName);

        if ($this->selectedBrandId === null) {
            $this->selectedBrandId = $brand->id;
        }
        $this->cancelBrand();
        $this->dispatch('notify', type: 'success', message: 'تم حفظ الماركة');
    }

    public function deleteBrand(int $id, CatalogService $service): void
    {
        $this->ensureCan('brands.delete');

        try {
            $service->deleteBrand(auth()->user(), Brand::findOrFail($id));
            if ($this->selectedBrandId === $id) {
                $this->selectedBrandId = null;
            }
            $this->dispatch('notify', type: 'success', message: 'تم حذف الماركة');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function editModel(int $id): void
    {
        $this->ensureCan('brands.edit');
        $model = CarModel::findOrFail($id);
        $this->editingModelId = $model->id;
        $this->modelName = $model->name;
        $this->resetValidation();
    }

    public function cancelModel(): void
    {
        $this->reset(['modelName', 'editingModelId']);
        $this->resetValidation();
    }

    public function saveModel(CatalogService $service): void
    {
        $this->ensureCan($this->editingModelId ? 'brands.edit' : 'brands.create');
        abort_if($this->selectedBrandId === null, 422);

        $this->modelName = trim($this->modelName);
        $this->validate([
            'modelName' => [
                'required', 'string', 'max:80',
                Rule::unique('car_models', 'name')
                    ->where('brand_id', $this->selectedBrandId)
                    ->ignore($this->editingModelId),
            ],
        ], [], ['modelName' => 'اسم الموديل']);

        $service->saveModel(
            auth()->user(),
            Brand::findOrFail($this->selectedBrandId),
            $this->editingModelId ? CarModel::findOrFail($this->editingModelId) : null,
            $this->modelName,
        );

        $this->cancelModel();
        $this->dispatch('notify', type: 'success', message: 'تم حفظ الموديل');
    }

    public function deleteModel(int $id, CatalogService $service): void
    {
        $this->ensureCan('brands.delete');

        try {
            $service->deleteModel(auth()->user(), CarModel::findOrFail($id));
            $this->dispatch('notify', type: 'success', message: 'تم حذف الموديل');
        } catch (BusinessRuleException $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.catalog.index', [
            'brands' => Brand::withCount('models')->orderBy('name')->get(),
            'models' => $this->selectedBrandId
                ? CarModel::where('brand_id', $this->selectedBrandId)->orderBy('name')->get()
                : collect(),
            'selectedBrand' => $this->selectedBrandId ? Brand::find($this->selectedBrandId) : null,
        ]);
    }
}
