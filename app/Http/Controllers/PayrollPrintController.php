<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Models\PayrollPayment;
use App\Services\ActivityLogger;
use App\Services\MoneyMovement;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;

class PayrollPrintController extends Controller
{
    public function sheet(int $payrollId): View
    {
        $payroll = Payroll::with(['items.employee.department'])->findOrFail($payrollId);

        ActivityLogger::log('print', 'payroll', $payroll, 'طباعة مسير رواتب '.$payroll->period);

        return view('payroll.sheet', ['payroll' => $payroll, 'showroom' => app(SettingsService::class)->showroom()]);
    }

    public function voucher(int $paymentId): View
    {
        $payment = PayrollPayment::with(['item.employee.jobTitle', 'item.payroll', 'payer'])->findOrFail($paymentId);

        ActivityLogger::log('print', 'payroll', $payment->item->payroll, 'طباعة سند صرف راتب '.$payment->item->employee->full_name);

        return view('payroll.voucher', [
            'payment' => $payment,
            'showroom' => app(SettingsService::class)->showroom(),
            'methods' => MoneyMovement::METHODS,
        ]);
    }
}
