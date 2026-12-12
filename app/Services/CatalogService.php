<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\CarModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    public function saveBrand(User $actor, ?Brand $brand, string $name): Brand
    {
        $name = trim($name);

        return DB::transaction(function () use ($brand, $name) {
            if ($brand) {
                $old = $brand->name;
                $brand->update(['name' => $name]);
                ActivityLogger::log('update', 'brands', $brand, "تعديل الماركة {$old} إلى {$name}", ['name' => $old], ['name' => $name]);

                return $brand;
            }

            $brand = Brand::create(['name' => $name]);
            ActivityLogger::log('create', 'brands', $brand, "إضافة الماركة {$name}", null, ['name' => $name]);

            return $brand;
        });
    }

    public function deleteBrand(User $actor, Brand $brand): void
    {
        if ($brand->models()->exists() || $brand->cars()->withTrashed()->exists()) {
            throw new BusinessRuleException('لا يمكن حذف ماركة مرتبطة بموديلات أو سيارات.');
        }

        DB::transaction(function () use ($brand) {
            $name = $brand->name;
            $brand->delete();
            ActivityLogger::log('delete', 'brands', null, "حذف الماركة {$name}", ['name' => $name], null);
        });
    }

    public function saveModel(User $actor, Brand $brand, ?CarModel $model, string $name): CarModel
    {
        $name = trim($name);

        return DB::transaction(function () use ($brand, $model, $name) {
            if ($model) {
                $old = $model->name;
                $model->update(['name' => $name]);
                ActivityLogger::log('update', 'brands', $model, "تعديل الموديل {$old} إلى {$name}", ['name' => $old], ['name' => $name]);

                return $model;
            }

            $model = CarModel::create(['brand_id' => $brand->id, 'name' => $name]);
            ActivityLogger::log('create', 'brands', $model, "إضافة الموديل {$name} للماركة {$brand->name}", null, ['name' => $name]);

            return $model;
        });
    }

    public function deleteModel(User $actor, CarModel $model): void
    {
        if ($model->cars()->withTrashed()->exists()) {
            throw new BusinessRuleException('لا يمكن حذف موديل مرتبط بسيارات.');
        }

        DB::transaction(function () use ($model) {
            $name = $model->name;
            $model->delete();
            ActivityLogger::log('delete', 'brands', null, "حذف الموديل {$name}", ['name' => $name], null);
        });
    }
}
