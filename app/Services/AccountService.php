<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\FinancialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountService
{
    /**
     * @param  array{code:string, name:string, type:string, parent_id:?int, is_postable:bool, is_active:bool}  $data
     */
    public function save(User $actor, ?FinancialAccount $account, array $data): FinancialAccount
    {
        $type = AccountType::from($data['type']);
        $postable = (bool) $data['is_postable'];
        $active = (bool) $data['is_active'];
        $parent = null;

        if (! empty($data['parent_id'])) {
            $parent = FinancialAccount::find($data['parent_id']);
            if (! $parent) {
                throw new BusinessRuleException('الحساب الأب غير موجود.');
            }
            if ($parent->is_postable) {
                throw new BusinessRuleException('الحساب الأب يجب أن يكون حساباً رئيسياً (غير قابل للترحيل).');
            }
            if ($parent->type !== $type) {
                throw new BusinessRuleException('نوع الحساب يجب أن يطابق نوع الحساب الأب.');
            }
            if ($account && $parent->id === $account->id) {
                throw new BusinessRuleException('لا يمكن جعل الحساب أباً لنفسه.');
            }
        }

        if ($account) {
            $hasLines = $account->lines()->exists();
            $typeChanged = $account->type !== $type;
            $postableChanged = $account->is_postable !== $postable;

            if ($account->is_system && ($typeChanged || $postableChanged || ! $active)) {
                throw new BusinessRuleException('لا يمكن تغيير نوع حساب النظام أو تعطيله.');
            }
            if ($hasLines && ($typeChanged || $postableChanged)) {
                throw new BusinessRuleException('لا يمكن تغيير نوع أو خاصية ترحيل حساب عليه قيود.');
            }
            if ($account->is_active && ! $active) {
                $balance = app(LedgerService::class)->signedBalanceMinor($account);
                if ($balance !== 0) {
                    throw new BusinessRuleException('لا يمكن تعطيل حساب رصيده لا يساوي صفراً.');
                }
            }
            if ($account->is_system && $account->code !== $data['code']) {
                throw new BusinessRuleException('لا يمكن تغيير كود حساب النظام.');
            }
        }

        return DB::transaction(function () use ($account, $data, $type, $postable, $active, $parent) {
            $payload = [
                'code' => trim($data['code']),
                'name' => trim($data['name']),
                'type' => $type,
                'parent_id' => $parent?->id,
                'is_postable' => $postable,
                'is_active' => $active,
            ];

            if ($account) {
                $old = $account->only(['code', 'name', 'is_postable', 'is_active']);
                $account->update($payload);
                ActivityLogger::log('update', 'accounting', $account, "تعديل الحساب {$account->code}", $old, $account->only(['code', 'name', 'is_postable', 'is_active']));

                return $account;
            }

            $account = FinancialAccount::create($payload + ['is_system' => false]);
            ActivityLogger::log('create', 'accounting', $account, "إنشاء الحساب {$account->code} - {$account->name}", null, $account->only(['code', 'name', 'type']));

            return $account;
        });
    }
}
