<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * المدخل الوحيد لتسجيل القيود. كل حركة مالية في النظام تمر من هنا.
 */
class JournalService
{
    /**
     * @param  array{date:string, description:string, lines:array<int, array>, is_manual?:bool, source_type?:?string, source_id?:?int, reversal_of_id?:?int, cashbox_session_id?:?int}  $data
     */
    public function post(array $data, User $user): JournalEntry
    {
        $lines = array_values($data['lines'] ?? []);

        if (count($lines) < 2) {
            throw new BusinessRuleException('القيد يجب أن يحتوي على سطرين على الأقل.');
        }

        $prepared = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $debit = Money::toMinor($line['debit'] ?? 0);
            $credit = Money::toMinor($line['credit'] ?? 0);

            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw new BusinessRuleException('كل سطر يجب أن يكون مديناً أو دائناً فقط وبمبلغ أكبر من صفر.');
            }
            if (empty($line['account_id'])) {
                throw new BusinessRuleException('يجب تحديد الحساب في كل سطر.');
            }

            $prepared[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => $debit,
                'credit' => $credit,
                'description' => $line['description'] ?? null,
            ];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if ($totalDebit !== $totalCredit) {
            throw new BusinessRuleException('القيد غير متوازن: مجموع المدين لا يساوي مجموع الدائن.');
        }

        $ids = array_values(array_unique(array_column($prepared, 'account_id')));
        $accounts = FinancialAccount::whereIn('id', $ids)->get()->keyBy('id');

        if ($accounts->count() !== count($ids)) {
            throw new BusinessRuleException('أحد الحسابات المحددة غير موجود.');
        }

        foreach ($accounts as $account) {
            if (! $account->is_active || ! $account->is_postable) {
                throw new BusinessRuleException("الحساب «{$account->name}» غير متاح للترحيل.");
            }
            if (! empty($data['is_manual']) && $account->system_key === 'cash') {
                throw new BusinessRuleException('لا يمكن استخدام حساب الصندوق في قيد يدوي، استخدم شاشة الصندوق.');
            }
        }

        return DB::transaction(function () use ($data, $user, $prepared, $totalDebit) {
            $entry = JournalEntry::create([
                'entry_number' => app(SequenceService::class)->next('journal', 'JE-'),
                'entry_date' => $data['date'],
                'description' => $data['description'],
                'status' => JournalEntry::STATUS_POSTED,
                'is_manual' => ! empty($data['is_manual']),
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'reversal_of_id' => $data['reversal_of_id'] ?? null,
                'cashbox_session_id' => $data['cashbox_session_id'] ?? null,
                'total_amount' => Money::fromMinor($totalDebit),
                'created_by' => $user->id,
            ]);

            foreach ($prepared as $line) {
                $entry->lines()->create([
                    'account_id' => $line['account_id'],
                    'debit' => Money::fromMinor($line['debit']),
                    'credit' => Money::fromMinor($line['credit']),
                    'description' => $line['description'],
                ]);
            }

            ActivityLogger::log(
                'post',
                'accounting',
                $entry,
                "ترحيل القيد {$entry->entry_number}",
                null,
                ['total' => $entry->total_amount, 'lines' => count($prepared)],
                $user->id,
            );

            return $entry->load('lines');
        });
    }

    /** قيود الفواتير ودفعاتها تُلغى من شاشة المبيعات فقط حتى لا تختل أرصدة العمليات. */
    private function assertReversibleDirectly(JournalEntry $entry): void
    {
        if (in_array($entry->source_type, ['sale', 'sale_payment'], true)) {
            throw new BusinessRuleException('هذا القيد مرتبط بفاتورة بيع؛ ألغِ الفاتورة من شاشة المبيعات.');
        }
        if (in_array($entry->source_type, ['expense', 'purchase', 'purchase_payment', 'maintenance', 'maintenance_payment'], true)) {
            throw new BusinessRuleException('هذا القيد مرتبط بمصروف أو مشتريات أو صيانة ويُعالج من شاشته.');
        }
        if (in_array($entry->source_type, ['payroll', 'payroll_payment', 'employee_advance'], true)) {
            throw new BusinessRuleException('هذا القيد مرتبط بالرواتب أو السلف ويُعالج من شاشاتها.');
        }
        if (in_array($entry->source_type, ['rental', 'rental_payment', 'rental_deposit', 'rental_charge'], true)) {
            throw new BusinessRuleException('هذا القيد مرتبط بعقد تأجير ولا يُعكس من شاشة القيود.');
        }

        if ($entry->source_type === 'car') {
            $car = \App\Models\Car::withTrashed()->find($entry->source_id);
            if ($car && $car->status === \App\Enums\CarStatus::Sold) {
                throw new BusinessRuleException('لا يمكن عكس قيد شراء سيارة مباعة.');
            }
            if (\App\Models\Purchase::where('car_id', $entry->source_id)->where('type', 'car')->where('status', 'open')->where('paid_amount', '>', 0)->exists()) {
                throw new BusinessRuleException('لا يمكن عكس قيد شراء سيارة سُددت دفعات من مستحقها للمورد.');
            }
        }
    }

    /** عكس قيد بقيد معاكس موثق، دون تعديل القيد الأصلي. */
    public function reverse(JournalEntry $entry, string $reason, User $user, bool $ownerCall = false): JournalEntry
    {
        if (! $ownerCall) {
            $this->assertReversibleDirectly($entry);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('سبب العكس مطلوب.');
        }

        return DB::transaction(function () use ($entry, $reason, $user) {
            $locked = JournalEntry::with('lines')->lockForUpdate()->findOrFail($entry->id);

            if ($locked->status !== JournalEntry::STATUS_POSTED) {
                throw new BusinessRuleException('هذا القيد معكوس مسبقاً.');
            }
            if ($locked->reversal_of_id !== null) {
                throw new BusinessRuleException('لا يمكن عكس قيد عكسي.');
            }

            $lines = $locked->lines->map(fn ($l) => [
                'account_id' => $l->account_id,
                'debit' => $l->credit,
                'credit' => $l->debit,
                'description' => $l->description,
            ])->all();

            $openSession = \App\Models\CashboxSession::where('status', \App\Models\CashboxSession::OPEN)->first();

            $reversal = $this->post([
                'date' => now()->toDateString(),
                'description' => "عكس القيد {$locked->entry_number}: {$reason}",
                'lines' => $lines,
                'reversal_of_id' => $locked->id,
                'cashbox_session_id' => $openSession?->id,
            ], $user);

            $locked->forceFill([
                'status' => JournalEntry::STATUS_REVERSED,
                'reversed_by_id' => $reversal->id,
            ])->save();

            if ($locked->source_type === 'car') {
                \App\Models\Purchase::where('car_id', $locked->source_id)->where('type', 'car')->where('status', 'open')
                    ->update(['status' => 'cancelled', 'cancel_reason' => 'عُكس قيد شراء السيارة']);
            }

            ActivityLogger::log(
                'reverse',
                'accounting',
                $locked,
                "عكس القيد {$locked->entry_number} بالقيد {$reversal->entry_number}: {$reason}",
                ['status' => JournalEntry::STATUS_POSTED],
                ['status' => JournalEntry::STATUS_REVERSED, 'reversal' => $reversal->entry_number],
                $user->id,
            );

            return $reversal;
        });
    }
}
