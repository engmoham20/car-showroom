<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\Money;

/**
 * توجيه القبض والدفع إلى الصندوق (جلسة مفتوحة) أو البنك أو المحفظة.
 */
class MoneyMovement
{
    public const METHODS = SaleService::METHODS;

    public function account(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    public function in(User $actor, string $method, FinancialAccount $credit, int $minor, string $date, string $description, string $sourceType, int $sourceId): JournalEntry
    {
        $this->assertMethod($method);
        $amount = Money::fromMinor($minor);

        if ($method === 'cash') {
            return app(CashboxService::class)->receiveToCash($actor, $credit, $amount, $date, $description, $sourceType, $sourceId);
        }

        return app(JournalService::class)->post([
            'date' => $date,
            'description' => $description,
            'lines' => [
                ['account_id' => $this->account($method)->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $credit->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ], $actor);
    }

    public function out(User $actor, string $method, FinancialAccount $debit, int $minor, string $date, string $description, string $sourceType, int $sourceId): JournalEntry
    {
        $this->assertMethod($method);
        $amount = Money::fromMinor($minor);

        if ($method === 'cash') {
            return app(CashboxService::class)->payFromCash($actor, $debit, $amount, $date, $description, $sourceType, $sourceId);
        }

        $source = $this->account($method);
        if (app(LedgerService::class)->signedBalanceMinor($source) < $minor) {
            throw new BusinessRuleException('رصيد الحساب المالي غير كافٍ لإتمام الدفع.');
        }

        return app(JournalService::class)->post([
            'date' => $date,
            'description' => $description,
            'lines' => [
                ['account_id' => $debit->id, 'debit' => $amount, 'credit' => 0],
                ['account_id' => $source->id, 'debit' => 0, 'credit' => $amount],
            ],
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ], $actor);
    }

    private function assertMethod(string $method): void
    {
        if (! isset(self::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة دفع صالحة.');
        }
    }
}
