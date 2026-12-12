<?php

namespace App\Http\Controllers;

use App\Models\RentalContract;
use App\Services\ActivityLogger;
use App\Services\RentalService;
use App\Services\SettingsService;
use Illuminate\Contracts\View\View;

class RentalContractController extends Controller
{
    public function __invoke(int $contractId): View
    {
        $contract = RentalContract::visibleTo(auth()->user())
            ->with(['car.brand', 'car.carModel', 'employee', 'payments', 'charges', 'inspections'])
            ->findOrFail($contractId);

        ActivityLogger::log('print', 'rentals', $contract, 'طباعة عقد التأجير '.$contract->contract_number);

        return view('rentals.contract', [
            'contract' => $contract,
            'showroom' => app(SettingsService::class)->showroom(),
            'fuels' => RentalService::FUEL,
            'chargeTypes' => RentalService::CHARGE_TYPES,
        ]);
    }
}
