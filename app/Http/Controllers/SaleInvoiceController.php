<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Services\ActivityLogger;
use App\Services\SaleService;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;

class SaleInvoiceController extends Controller
{
    public function __invoke(int $saleId): View
    {
        $sale = Sale::visibleTo(auth()->user())
            ->with(['car.brand', 'car.carModel', 'employee', 'payments'])
            ->findOrFail($saleId);

        ActivityLogger::log('print', 'sales', $sale, 'طباعة الفاتورة '.$sale->invoice_number);

        return view('sales.invoice', [
            'sale' => $sale,
            'showroom' => app(SettingsService::class)->showroom(),
            'methods' => SaleService::METHODS,
        ]);
    }
}
