<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AdvanceRepayment;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBonus;
use App\Models\EmployeeDeduction;
use App\Models\JournalEntry;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * مسير الرواتب الشهري: توليد (مسودة) ← اعتماد (قيد استحقاق) ← صرف على دفعات.
 *
 * قيد الاعتماد:
 *   مدين الرواتب والأجور (الإجمالي − الخصومات التي تخفض المصروف)
 *   دائن سلف الموظفين (أقساط السلف + الخصومات المستردة من ذمة الموظف)
 *   دائن رواتب مستحقة (الصافي)
 */
class PayrollService
{
    public function generate(User $actor, string $period): Payroll
    {
        $end = $this->periodEnd($period);

        return DB::transaction(function () use ($actor, $period, $end) {
            $payroll = Payroll::where('period', $period)->lockForUpdate()->first();

            if ($payroll && $payroll->status !== Payroll::DRAFT) {
                throw new BusinessRuleException('مسير هذا الشهر معتمد. أعد فتحه أولاً إن لزم التعديل.');
            }

            $payroll ??= Payroll::create(['period' => $period, 'status' => Payroll::DRAFT, 'created_by' => $actor->id]);

            $this->buildItems($payroll, $end, false);

            ActivityLogger::log('generate', 'payroll', $payroll, "توليد مسير رواتب {$period}", null, ['total_net' => $payroll->total_net], $actor->id);

            return $payroll->fresh();
        });
    }

    public function approve(User $actor, Payroll $payroll): Payroll
    {
        return DB::transaction(function () use ($actor, $payroll) {
            $locked = Payroll::lockForUpdate()->findOrFail($payroll->id);

            if ($locked->status !== Payroll::DRAFT) {
                throw new BusinessRuleException('المسير معتمد مسبقاً.');
            }

            // نعيد الحساب لحظة الاعتماد لضمان حداثة الخصومات والسلف، ثم نربطها بالمسير.
            $this->buildItems($locked, $this->periodEnd($locked->period), true);

            $items = $locked->items()->get();
            $gross = $items->sum(fn ($i) => Money::toMinor($i->gross));
            $dExp = $items->sum(fn ($i) => Money::toMinor($i->deductions_expense));
            $dRec = $items->sum(fn ($i) => Money::toMinor($i->deductions_receivable));
            $adv = $items->sum(fn ($i) => Money::toMinor($i->advances_total));
            $net = $items->sum(fn ($i) => Money::toMinor($i->net));

            $debitExpense = $gross - $dExp;
            $creditReceivable = $adv + $dRec;

            $entryId = null;
            if ($debitExpense > 0) {
                $money = app(MoneyMovement::class);
                $lines = [['account_id' => $money->account('salaries')->id, 'debit' => Money::fromMinor($debitExpense), 'credit' => 0]];
                if ($creditReceivable > 0) {
                    $lines[] = ['account_id' => $money->account('employee_advances')->id, 'debit' => 0, 'credit' => Money::fromMinor($creditReceivable)];
                }
                if ($net > 0) {
                    $lines[] = ['account_id' => $money->account('payroll_payable')->id, 'debit' => 0, 'credit' => Money::fromMinor($net)];
                }

                $entryId = app(JournalService::class)->post([
                    'date' => $this->periodEnd($locked->period)->toDateString(),
                    'description' => "استحقاق رواتب شهر {$locked->period}",
                    'lines' => $lines,
                    'source_type' => 'payroll',
                    'source_id' => $locked->id,
                ], $actor)->id;
            }

            $locked->forceFill([
                'status' => Payroll::APPROVED,
                'journal_entry_id' => $entryId,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            ActivityLogger::log('approve', 'payroll', $locked, "اعتماد مسير رواتب {$locked->period}", null, ['total_net' => $locked->total_net], $actor->id);

            return $locked;
        });
    }

    /** إعادة المسير لمسودة بعكس قيد الاعتماد؛ ممنوع بعد صرف أي دفعة. */
    public function reopen(User $actor, Payroll $payroll): Payroll
    {
        return DB::transaction(function () use ($actor, $payroll) {
            $locked = Payroll::lockForUpdate()->findOrFail($payroll->id);

            if ($locked->status !== Payroll::APPROVED) {
                throw new BusinessRuleException('المسير ليس معتمداً.');
            }

            $itemIds = $locked->items()->pluck('id');
            if (PayrollPayment::whereIn('payroll_item_id', $itemIds)->exists()) {
                throw new BusinessRuleException('لا يمكن إعادة فتح مسير صُرفت منه رواتب.');
            }

            if ($locked->journal_entry_id) {
                app(JournalService::class)->reverse(JournalEntry::findOrFail($locked->journal_entry_id), "إعادة فتح مسير {$locked->period}", $actor, true);
            }

            EmployeeBonus::whereIn('payroll_item_id', $itemIds)->update(['status' => 'pending', 'payroll_item_id' => null]);
            EmployeeDeduction::whereIn('payroll_item_id', $itemIds)->update(['status' => 'pending', 'payroll_item_id' => null]);

            foreach (AdvanceRepayment::whereIn('payroll_item_id', $itemIds)->get() as $repayment) {
                $advance = EmployeeAdvance::lockForUpdate()->find($repayment->employee_advance_id);
                if ($advance) {
                    $advance->forceFill([
                        'repaid_amount' => Money::fromMinor(Money::toMinor($advance->repaid_amount) - Money::toMinor($repayment->amount)),
                        'status' => 'active',
                    ])->save();
                }
                $repayment->delete();
            }

            $locked->forceFill(['status' => Payroll::DRAFT, 'journal_entry_id' => null, 'approved_by' => null, 'approved_at' => null])->save();

            ActivityLogger::log('reopen', 'payroll', $locked, "إعادة فتح مسير {$locked->period}", null, null, $actor->id);

            return $locked;
        });
    }

    /** صرف راتب موظف (كلياً أو جزئياً): مدين رواتب مستحقة / دائن الصندوق أو البنك. */
    public function pay(User $actor, PayrollItem $item, array $data): PayrollPayment
    {
        $minor = Money::toMinor($data['amount'] ?? 0);
        $method = $data['method'] ?? '';

        if ($minor <= 0) {
            throw new BusinessRuleException('المبلغ يجب أن يكون أكبر من صفر.');
        }
        if (! isset(MoneyMovement::METHODS[$method])) {
            throw new BusinessRuleException('اختر طريقة الدفع.');
        }

        return DB::transaction(function () use ($actor, $item, $data, $minor, $method) {
            $locked = PayrollItem::lockForUpdate()->findOrFail($item->id);
            $payroll = Payroll::findOrFail($locked->payroll_id);

            if ($payroll->status !== Payroll::APPROVED) {
                throw new BusinessRuleException('الصرف بعد اعتماد المسير فقط.');
            }
            if ($minor > $locked->remainingMinor()) {
                throw new BusinessRuleException('المبلغ يتجاوز المتبقي من راتب الموظف.');
            }

            $employee = Employee::withTrashed()->find($locked->employee_id);
            $date = $data['date'] ?? now()->toDateString();
            $money = app(MoneyMovement::class);

            $entry = $money->out($actor, $method, $money->account('payroll_payable'), $minor, $date, "صرف راتب {$payroll->period} - {$employee->full_name}", 'payroll_payment', $locked->id);

            $payment = PayrollPayment::create([
                'payroll_item_id' => $locked->id, 'amount' => Money::fromMinor($minor), 'method' => $method,
                'payment_date' => $date, 'journal_entry_id' => $entry->id,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'paid_by' => $actor->id,
            ]);

            $locked->forceFill(['paid_amount' => Money::fromMinor(Money::toMinor($locked->paid_amount) + $minor)])->save();

            ActivityLogger::log('pay', 'payroll', $payroll, 'صرف '.Money::fromMinor($minor)." من راتب {$employee->full_name} ({$payroll->period})", null, ['method' => $method], $actor->id);

            return $payment;
        });
    }

    // ------------------------------------------------------------------ داخلي

    private function periodEnd(string $period): Carbon
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new BusinessRuleException('صيغة الشهر غير صالحة.');
        }

        $end = Carbon::createFromFormat('Y-m-d', $period.'-01')->endOfMonth()->startOfDay();

        if ($end->copy()->startOfMonth()->gt(now()->startOfMonth())) {
            throw new BusinessRuleException('لا يمكن توليد مسير لشهر مستقبلي.');
        }

        return $end;
    }

    private function buildItems(Payroll $payroll, Carbon $end, bool $link): void
    {
        $payroll->items()->delete();
        $endDate = $end->toDateString();

        $employees = Employee::whereIn('status', ['active', 'on_leave'])
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhere('hire_date', '<=', $endDate))
            ->orderBy('full_name')->get();

        if ($employees->isEmpty()) {
            throw new BusinessRuleException('لا يوجد موظفون مستحقون لهذا الشهر.');
        }

        $totals = ['gross' => 0, 'ded' => 0, 'adv' => 0, 'net' => 0];

        foreach ($employees as $employee) {
            $allowances = $employee->allowances()->where('is_active', true)->get();
            $allowTotal = $allowances->sum(fn ($a) => Money::toMinor($a->amount));

            $bonuses = EmployeeBonus::where('employee_id', $employee->id)->where('status', 'pending')->whereDate('bonus_date', '<=', $endDate)->get();
            $bonusTotal = $bonuses->sum(fn ($b) => Money::toMinor($b->amount));

            $deductions = EmployeeDeduction::where('employee_id', $employee->id)->where('status', 'pending')->whereDate('deduction_date', '<=', $endDate)->get();
            $dExp = $deductions->where('credit_to', 'salary_expense')->sum(fn ($d) => Money::toMinor($d->amount));
            $dRec = $deductions->where('credit_to', 'employee_receivable')->sum(fn ($d) => Money::toMinor($d->amount));

            $repayments = [];
            $advTotal = 0;
            $advances = EmployeeAdvance::where('employee_id', $employee->id)->where('status', 'active')->whereDate('advance_date', '<=', $endDate)->get();
            foreach ($advances as $advance) {
                $installment = Money::toMinor($advance->installment);
                $part = $installment > 0 ? min($installment, $advance->remainingMinor()) : 0;
                if ($part > 0) {
                    $repayments[] = [$advance, $part];
                    $advTotal += $part;
                }
            }

            $base = Money::toMinor($employee->base_salary);
            $gross = $base + $allowTotal + $bonusTotal;
            $net = $gross - $dExp - $dRec - $advTotal;

            if ($link && $net < 0) {
                throw new BusinessRuleException("صافي راتب {$employee->full_name} سالب (".Money::fromMinor($net).'). عدّل الخصومات أو السلف ثم أعد التوليد.');
            }

            $item = $payroll->items()->create([
                'employee_id' => $employee->id,
                'base_salary' => Money::fromMinor($base),
                'allowances_total' => Money::fromMinor($allowTotal),
                'bonuses_total' => Money::fromMinor($bonusTotal),
                'gross' => Money::fromMinor($gross),
                'deductions_expense' => Money::fromMinor($dExp),
                'deductions_receivable' => Money::fromMinor($dRec),
                'advances_total' => Money::fromMinor($advTotal),
                'net' => Money::fromMinor($net),
                'paid_amount' => '0.00',
                'allowances_detail' => $allowances->map(fn ($a) => ['name' => $a->name, 'amount' => $a->amount])->values()->all(),
            ]);

            if ($link) {
                foreach ($bonuses as $bonus) {
                    $bonus->update(['status' => 'applied', 'payroll_item_id' => $item->id]);
                }
                foreach ($deductions as $deduction) {
                    $deduction->update(['status' => 'applied', 'payroll_item_id' => $item->id]);
                }
                foreach ($repayments as [$advance, $part]) {
                    AdvanceRepayment::create(['employee_advance_id' => $advance->id, 'payroll_item_id' => $item->id, 'amount' => Money::fromMinor($part)]);
                    $repaid = Money::toMinor($advance->repaid_amount) + $part;
                    $advance->forceFill([
                        'repaid_amount' => Money::fromMinor($repaid),
                        'status' => $repaid >= Money::toMinor($advance->amount) ? 'settled' : 'active',
                    ])->save();
                }
            }

            $totals['gross'] += $gross;
            $totals['ded'] += $dExp + $dRec;
            $totals['adv'] += $advTotal;
            $totals['net'] += $net;
        }

        $payroll->forceFill([
            'total_gross' => Money::fromMinor($totals['gross']),
            'total_deductions' => Money::fromMinor($totals['ded']),
            'total_advances' => Money::fromMinor($totals['adv']),
            'total_net' => Money::fromMinor($totals['net']),
        ])->save();
    }
}
