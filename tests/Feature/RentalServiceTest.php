<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\FinancialAccount;
use App\Models\RentalContract;
use App\Models\RentalPayment;
use App\Models\User;
use App\Services\CarService;
use App\Services\CashboxService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\RentalService;
use App\Services\SaleService;
use App\Support\PermissionRegistry;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalServiceTest extends TestCase
{
    use RefreshDatabase;

    private RentalService $rentals;

    private LedgerService $ledger;

    private CashboxService $cashbox;

    private User $admin;

    private Brand $brand;

    private CarModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);

        $this->rentals = app(RentalService::class);
        $this->ledger = app(LedgerService::class);
        $this->cashbox = app(CashboxService::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(PermissionRegistry::SUPER_ADMIN);

        $this->brand = Brand::create(['name' => 'تويوتا']);
        $this->model = CarModel::create(['brand_id' => $this->brand->id, 'name' => 'هايلكس']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function acc(string $key): FinancialAccount
    {
        return FinancialAccount::where('system_key', $key)->firstOrFail();
    }

    private function bal(string $key): int
    {
        return $this->ledger->signedBalanceMinor($this->acc($key));
    }

    private function car(string $vin = 'R1', array $override = []): Car
    {
        return app(CarService::class)->create($this->admin, array_merge([
            'brand_id' => $this->brand->id, 'car_model_id' => $this->model->id, 'year' => '2022', 'vin' => $vin,
            'fuel_type' => 'petrol', 'transmission' => 'automatic', 'condition' => 'used', 'mileage' => '1000',
            'purchase_price' => '0', 'extra_costs' => '0', 'sale_price' => '5000',
            'rent_daily' => '100', 'rent_weekly' => '600', 'rent_monthly' => '2000', 'rent_deposit' => '1000',
            'is_for_sale' => true, 'is_for_rent' => true,
        ], $override), null);
    }

    private function data(Car $car, array $override = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'renter_name' => 'سالم',
            'renter_phone' => '777000',
            'start_at' => now()->addHour()->format('Y-m-d H:i'),
            'end_at' => now()->addDays(3)->addHour()->format('Y-m-d H:i'),
            'discount' => '0',
            'deposit_paid' => '0',
            'deposit_method' => 'cash',
        ], $override);
    }

    private function openCash(string $fund = '5000'): void
    {
        $this->cashbox->open($this->admin);
        $this->cashbox->record($this->admin, 'funding', $fund, now()->toDateString(), null, null);
    }

    private function handover(RentalContract $c): RentalContract
    {
        return $this->rentals->handover($this->admin, $c, ['odometer' => '1000', 'fuel' => 'full']);
    }

    public function test_quote_uses_month_week_day_tiers(): void
    {
        $car = $this->car();
        $start = Carbon::parse('2026-12-01 10:00');

        $this->assertSame(30000, $this->rentals->quote($car, $start, $start->copy()->addDays(3))['subtotal']);
        $this->assertSame(60000, $this->rentals->quote($car, $start, $start->copy()->addDays(7))['subtotal']);
        $this->assertSame(90000, $this->rentals->quote($car, $start, $start->copy()->addDays(10))['subtotal']);
        $this->assertSame(210000, $this->rentals->quote($car, $start, $start->copy()->addDays(31))['subtotal']);
        $this->assertSame(2, $this->rentals->quote($car, $start, $start->copy()->addHours(36))['days']);
    }

    public function test_create_reserves_without_revenue(): void
    {
        $car = $this->car();

        $c = $this->rentals->create($this->admin, $this->data($car));

        $this->assertSame('RNT-000001', $c->contract_number);
        $this->assertSame(RentalContract::RESERVED, $c->status);
        $this->assertSame(3, $c->days);
        $this->assertSame('300.00', $c->total_amount);
        $this->assertSame('1000.00', $c->deposit_amount);
        $this->assertSame(0, $this->bal('rental_revenue'));
        $this->assertSame(CarStatus::Available, $car->fresh()->status);
    }

    public function test_deposit_is_a_liability_not_revenue(): void
    {
        $this->openCash();
        $car = $this->car();

        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_paid' => '400']));

        $this->assertSame('400.00', $c->deposit_received);
        $this->assertSame(40000, $this->bal('rental_deposits'));
        $this->assertSame(0, $this->bal('rental_revenue'));
        $this->assertSame(540000, $this->cashbox->balanceMinor());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_overlapping_booking_is_rejected_but_adjacent_is_allowed(): void
    {
        $car = $this->car();
        $first = $this->rentals->create($this->admin, $this->data($car));

        try {
            $this->rentals->create($this->admin, $this->data($car, [
                'start_at' => now()->addDays(2)->format('Y-m-d H:i'),
                'end_at' => now()->addDays(5)->format('Y-m-d H:i'),
            ]));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('RNT-000001', $e->getMessage());
        }

        $adjacent = $this->rentals->create($this->admin, $this->data($car, [
            'start_at' => $first->end_at->format('Y-m-d H:i'),
            'end_at' => $first->end_at->copy()->addDays(2)->format('Y-m-d H:i'),
        ]));

        $this->assertSame('RNT-000002', $adjacent->contract_number);
    }

    public function test_overdue_active_contract_blocks_new_overlapping_booking(): void
    {
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car, [
            'start_at' => now()->format('Y-m-d H:i'),
            'end_at' => now()->addHours(2)->format('Y-m-d H:i'),
        ]));
        $this->handover($c);

        Carbon::setTestNow(now()->addDays(2));
        $this->assertTrue($c->fresh()->isOverdue());

        // السيارة خارج المعرض ولم تُعد: أي حجز يبدأ قبل الآن يتعارض معها.
        $this->expectException(BusinessRuleException::class);
        $this->rentals->create($this->admin, $this->data($car, [
            'start_at' => now()->startOfDay()->format('Y-m-d H:i'),
            'end_at' => now()->addDay()->format('Y-m-d H:i'),
        ]));
    }

    public function test_car_must_be_rentable(): void
    {
        $notForRent = $this->car('N1', ['is_for_rent' => false]);

        try {
            $this->rentals->create($this->admin, $this->data($notForRent));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $sold = $this->car('N2');
        $sold->update(['status' => CarStatus::Sold]);

        $this->expectException(BusinessRuleException::class);
        $this->rentals->create($this->admin, $this->data($sold));
    }

    public function test_end_must_be_after_start_and_discount_less_than_subtotal(): void
    {
        $car = $this->car();

        try {
            $this->rentals->create($this->admin, $this->data($car, ['end_at' => now()->format('Y-m-d H:i')]));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        $this->rentals->create($this->admin, $this->data($car, ['discount' => '300']));
    }

    public function test_changing_deposit_requires_approval(): void
    {
        $agent = User::factory()->create();
        $agent->assignRole('تأجير');
        $car = $this->car();

        try {
            $this->rentals->create($agent, $this->data($car, ['deposit_amount' => '500']));
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_amount' => '500']));
        $this->assertSame('500.00', $c->deposit_amount);
    }

    public function test_handover_requires_deposit_unless_approver(): void
    {
        $this->openCash();
        $agent = User::factory()->create();
        $agent->assignRole('تأجير');
        $car = $this->car();
        $c = $this->rentals->create($agent, $this->data($car));

        try {
            $this->rentals->handover($agent, $c, ['odometer' => '1000', 'fuel' => 'full']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(CarStatus::Available, $car->fresh()->status);
        }

        $this->rentals->receiveDeposit($agent, $c, ['amount' => '1000', 'method' => 'cash']);
        $active = $this->rentals->handover($agent, $c->fresh(), ['odometer' => '1000', 'fuel' => 'full']);

        $this->assertSame(RentalContract::ACTIVE, $active->status);
    }

    public function test_handover_posts_revenue_and_marks_car_rented(): void
    {
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car));

        $active = $this->handover($c);

        $this->assertSame(30000, $this->bal('receivables'));
        $this->assertSame(30000, $this->bal('rental_revenue'));
        $this->assertSame(CarStatus::Rented, $car->fresh()->status);
        $this->assertSame(1000, $active->odometer_out);
        $this->assertSame(1, $active->inspections()->where('type', 'pickup')->count());
        $this->assertTrue($this->ledger->trialBalance()['balanced']);

        $this->expectException(BusinessRuleException::class);
        $this->handover($active);
    }

    public function test_cannot_hand_over_when_car_is_not_available(): void
    {
        $car = $this->car();
        $a = $this->rentals->create($this->admin, $this->data($car));
        $b = $this->rentals->create($this->admin, $this->data($car, [
            'start_at' => now()->addDays(10)->format('Y-m-d H:i'),
            'end_at' => now()->addDays(12)->format('Y-m-d H:i'),
        ]));
        $this->handover($a);

        $this->expectException(BusinessRuleException::class);
        $this->handover($b);
    }

    public function test_rent_payments_rules(): void
    {
        $this->openCash();
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car));

        try {
            $this->rentals->addPayment($this->admin, $c, ['amount' => '100', 'method' => 'cash']);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $c = $this->handover($c);
        $this->rentals->addPayment($this->admin, $c, ['amount' => '100', 'method' => 'cash']);
        $this->rentals->addPayment($this->admin, $c->fresh(), ['amount' => '100', 'method' => 'bank']);

        $this->assertSame('200.00', $c->fresh()->paid_amount);
        $this->assertSame(10000, $this->bal('receivables'));

        $this->expectException(BusinessRuleException::class);
        $this->rentals->addPayment($this->admin, $c->fresh(), ['amount' => '100.01', 'method' => 'bank']);
    }

    public function test_return_with_charges_deposit_applied_and_refunded(): void
    {
        $this->openCash('5000');
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_paid' => '1000']));
        $c = $this->handover($c);
        $this->rentals->addPayment($this->admin, $c, ['amount' => '300', 'method' => 'cash']);

        $done = $this->rentals->complete($this->admin, $c->fresh(), [
            'odometer' => '1500', 'fuel' => 'half', 'damages' => 'خدش',
            'charges' => [['type' => 'damage', 'amount' => '200', 'description' => 'خدش في الباب']],
            'apply_deposit' => true, 'refund_deposit' => true, 'refund_method' => 'cash',
        ]);

        $this->assertSame(RentalContract::COMPLETED, $done->status);
        $this->assertSame('200.00', $done->deposit_applied);
        $this->assertSame('800.00', $done->deposit_refunded);
        $this->assertSame(0, $done->balanceDueMinor());
        $this->assertSame(0, $done->depositHeldMinor());

        $this->assertSame(0, $this->bal('rental_deposits'));
        $this->assertSame(0, $this->bal('receivables'));
        $this->assertSame(50000, $this->bal('rental_revenue'));
        $this->assertSame(550000, $this->cashbox->balanceMinor());

        $fresh = $car->fresh();
        $this->assertSame(CarStatus::Available, $fresh->status);
        $this->assertSame(1500, (int) $fresh->mileage);
        $this->assertTrue($this->ledger->trialBalance()['balanced']);
    }

    public function test_return_can_keep_deposit_then_refund_later(): void
    {
        $this->openCash('5000');
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_paid' => '1000']));
        $c = $this->handover($c);

        $done = $this->rentals->complete($this->admin, $c->fresh(), [
            'odometer' => '1200', 'fuel' => 'full', 'apply_deposit' => true, 'refund_deposit' => false,
        ]);

        $this->assertSame('300.00', $done->deposit_applied);
        $this->assertSame(70000, $done->depositHeldMinor());

        $this->rentals->refundDeposit($this->admin, $done, ['amount' => '700', 'method' => 'cash']);
        $this->assertSame(0, $this->bal('rental_deposits'));

        $this->expectException(BusinessRuleException::class);
        $this->rentals->refundDeposit($this->admin, $done->fresh(), ['amount' => '1', 'method' => 'cash']);
    }

    public function test_return_odometer_cannot_be_lower_than_pickup(): void
    {
        $c = $this->handover($this->rentals->create($this->admin, $this->data($this->car())));

        $this->expectException(BusinessRuleException::class);
        $this->rentals->complete($this->admin, $c, ['odometer' => '900', 'fuel' => 'full']);
    }

    public function test_cancel_reserved_refunds_deposit_and_active_cannot_be_cancelled(): void
    {
        $this->openCash('5000');
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_paid' => '400']));

        $cancelled = $this->rentals->cancel($this->admin, $c, 'ألغى الحجز', 'cash');

        $this->assertSame(RentalContract::CANCELLED, $cancelled->status);
        $this->assertSame(0, $this->bal('rental_deposits'));
        $this->assertSame(500000, $this->cashbox->balanceMinor());

        $active = $this->handover($this->rentals->create($this->admin, $this->data($car)));
        $this->expectException(BusinessRuleException::class);
        $this->rentals->cancel($this->admin, $active, 'سبب', 'cash');
    }

    public function test_rental_entries_cannot_be_reversed_from_accounting(): void
    {
        $car = $this->car();
        $c = $this->rentals->create($this->admin, $this->data($car, ['deposit_paid' => '100', 'deposit_method' => 'bank']));
        $payment = RentalPayment::where('rental_contract_id', $c->id)->firstOrFail();

        $this->expectException(BusinessRuleException::class);
        app(JournalService::class)->reverse(\App\Models\JournalEntry::findOrFail($payment->journal_entry_id), 'محاولة', $this->admin);
    }

    public function test_car_with_open_rental_cannot_be_sold_or_archived(): void
    {
        $car = $this->car();
        $this->rentals->create($this->admin, $this->data($car));

        try {
            app(SaleService::class)->create($this->admin, [
                'car_id' => $car->id, 'buyer_name' => 'م', 'buyer_phone' => '1',
                'sale_date' => now()->toDateString(), 'price' => '5000',
            ]);
            $this->fail('expected exception');
        } catch (BusinessRuleException $e) {
            $this->assertTrue(true);
        }

        $this->expectException(BusinessRuleException::class);
        app(CarService::class)->archive($this->admin, $car->fresh());
    }

    public function test_visibility_scope(): void
    {
        $agent = User::factory()->create();
        $agent->assignRole('تأجير');

        $this->rentals->create($agent, $this->data($this->car('V1')));
        $this->rentals->create($this->admin, $this->data($this->car('V2')));

        $this->assertSame(1, RentalContract::visibleTo($agent)->count());
        $this->assertSame(2, RentalContract::visibleTo($this->admin)->count());
    }
}
