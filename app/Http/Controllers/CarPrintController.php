<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;

class CarPrintController extends Controller
{
    public function __invoke(int $carId): View
    {
        $car = Car::withTrashed()->with(['brand', 'carModel', 'images'])->findOrFail($carId);

        ActivityLogger::log('print', 'cars', $car, 'طباعة بطاقة السيارة '.$car->internal_number);

        return view('cars.print', ['car' => $car]);
    }
}
