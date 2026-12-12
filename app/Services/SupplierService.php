<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Supplier;
use App\Models\User;

class SupplierService
{
    public function save(User $actor, ?Supplier $supplier, array $data): Supplier
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new BusinessRuleException('اسم المورد مطلوب.');
        }

        $payload = [
            'name' => $name,
            'phone' => $this->clean($data['phone'] ?? null),
            'email' => $this->clean($data['email'] ?? null),
            'address' => $this->clean($data['address'] ?? null),
            'notes' => $this->clean($data['notes'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];

        if ($supplier) {
            if (! $payload['is_active'] && $supplier->balanceMinor() !== 0) {
                throw new BusinessRuleException('لا يمكن تعطيل مورد رصيده المستحق لا يساوي صفراً.');
            }
            $supplier->update($payload);
            ActivityLogger::log('update', 'suppliers', $supplier, "تعديل المورد {$supplier->name}", null, null, $actor->id);

            return $supplier;
        }

        $supplier = Supplier::create($payload);
        ActivityLogger::log('create', 'suppliers', $supplier, "إضافة المورد {$supplier->name}", null, null, $actor->id);

        return $supplier;
    }

    public function delete(User $actor, Supplier $supplier): void
    {
        if ($supplier->purchases()->exists() || $supplier->maintenanceRecords()->exists()) {
            throw new BusinessRuleException('لا يمكن حذف مورد له تعاملات. عطّله بدلاً من ذلك.');
        }

        $name = $supplier->name;
        $supplier->delete();
        ActivityLogger::log('delete', 'suppliers', null, "حذف المورد {$name}", null, null, $actor->id);
    }

    private function clean(?string $v): ?string
    {
        $v = $v === null ? '' : trim($v);

        return $v === '' ? null : $v;
    }
}
