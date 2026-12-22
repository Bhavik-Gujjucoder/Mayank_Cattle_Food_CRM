<?php

use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\DealerCreditService;
use App\Services\PaymentReceivableService;
use Database\Seeders\WeeklyReportPermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['admin', 'super admin', 'broker', 'dealer', 'transporter'] as $roleName) {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    }
    (new WeeklyReportPermissionSeeder)->run();
});

function returnAdmin(): User
{
    $user = User::factory()->create(['status' => 1]);
    $user->assignRole('admin');
    foreach (['add-dispatch', 'edit-dispatch', 'view-dispatch', 'view-order'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $user->givePermissionTo($perm);
    }

    return $user;
}

function returnSodaLine(int $qty = 100, float $price = 10): array
{
    $brand = BrandManagement::create(['name' => 'Return Brand '.uniqid(), 'status' => 1]);
    $broker = User::factory()->create(['status' => 1]);
    $broker->assignRole('broker');
    $dealerUser = User::factory()->create(['name' => 'Return Dealer', 'status' => 1]);
    $dealerUser->assignRole('dealer');
    $dealer = DealerManagement::create([
        'broker_id' => $broker->id,
        'brand_id' => $brand->id,
        'user_id' => $dealerUser->id,
        'code_no' => 'D-'.uniqid(),
        'firm_shop_name' => 'Return Firm',
        'firm_shop_address' => 'Addr',
    ]);
    $product = Product::create([
        'name' => 'Return Feed',
        'unit' => 'Bag',
        'brand_id' => $brand->id,
        'price' => 100,
        'status' => 1,
    ]);
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/'.uniqid(),
        'order_date' => now()->toDateString(),
        'dealer_id' => $dealer->id,
        'brand_id' => $brand->id,
        'broker_id' => $broker->id,
        'delivery_address' => 'Test Address',
        'status' => 1,
        'payment_status' => 'unpaid',
        'total_order_amount' => $qty * $price,
        'grand_total' => $qty * $price,
    ]);
    $orderItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'qty' => $qty,
        'unit_price' => $price,
        'total_price' => $qty * $price,
    ]);

    return compact('brand', 'dealer', 'product', 'order', 'orderItem');
}

it('cuts a trip return from the trip bill and from the order due charges', function () {
    $admin = returnAdmin();
    $this->actingAs($admin);
    $ctx = returnSodaLine(100, 10);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');
    $report = WeeklyReport::create([
        'report_date' => '2026-12-20',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'less_freight_per_qty' => 2,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01RT1234',
        'driver_contact' => '9876543210',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 20],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->first();
    $this->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    $dispatch = DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->first();
    $receivable = app(PaymentReceivableService::class);
    $credits = app(DealerCreditService::class);

    expect($receivable->summarizeTrip($trip->fresh())['balance_due'])->toBe(160.0)
        ->and($receivable->summarizeOrderPendingDispatches($ctx['order']->fresh()->dispatches)['total_balance_due'])->toBe(200.0)
        ->and((int) $ctx['orderItem']->fresh()->pendingQty())->toBe(80);

    $this->post(route('dispatch.returns.store', $dispatch), [
        'bags' => 5,
    ])->assertRedirect();

    $trip->refresh();
    $dispatch->refresh();
    $tripSummary = $receivable->summarizeTrip($trip);
    $orderDue = $receivable->summarizeOrderPendingDispatches($ctx['order']->fresh()->dispatches);

    expect((float) $credits->dispatchCut($dispatch))->toBe(50.0)
        ->and($tripSummary['credit_off'])->toBe(50.0)
        ->and($tripSummary['balance_due'])->toBe(110.0)
        ->and($orderDue['total_balance_due'])->toBe(150.0)
        ->and((int) $ctx['orderItem']->fresh()->pendingQty())->toBe(85)
        ->and((int) $dispatch->no_of_bags)->toBe(20)
        ->and($credits->returnedBags($dispatch))->toBe(5);

    $this->get(route('dispatch.orderHistory', $ctx['order']))
        ->assertOk()
        ->assertSee('150.00', false)
        ->assertSee('Partial return', false)
        ->assertSee('sales-return-row', false)
        ->assertSee('Returned', false);
});

it('still cuts a return from a dispatch that is not on a trip', function () {
    $admin = returnAdmin();
    $this->actingAs($admin);
    $ctx = returnSodaLine(40, 10);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');
    $dispatch = DispatchManagement::create([
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'no_of_bags' => 10,
        'dispatch_date' => '2026-12-20',
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01RT9999',
        'driver_contact' => '9876543210',
        'status' => DispatchManagement::STATUS_UNPAID,
        'accrued_late_fee' => 0,
        'less_freight_per_qty' => 1,
    ]);

    $receivable = app(PaymentReceivableService::class);
    expect($receivable->summarizeDispatch($dispatch)['balance_due'])->toBe(90.0);

    app(DealerCreditService::class)->recordReturn($dispatch, 4);

    $dispatch->refresh();
    expect($receivable->summarizeDispatch($dispatch)['balance_due'])->toBe(50.0)
        ->and($receivable->summarizeOrderPendingDispatches([$dispatch->fresh()])['total_balance_due'])->toBe(50.0)
        ->and((int) $ctx['orderItem']->fresh()->pendingQty())->toBe(34);
});

it('puts returned contract kg back to pending', function () {
    $admin = returnAdmin();
    $this->actingAs($admin);
    $ctx = returnSodaLine(0, 2000);
    $ctx['orderItem']->update([
        'qty' => 0,
        'contract_qty_kg' => 40000,
        'total_price' => 80000000,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');
    $dispatch = DispatchManagement::create([
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'no_of_bags' => 75,
        'bag_kg' => 40,
        'dispatch_kg' => 3000,
        'line_role' => 'main',
        'dispatch_date' => '2026-12-20',
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01RT4040',
        'driver_contact' => '9876543210',
        'status' => DispatchManagement::STATUS_UNPAID,
        'accrued_late_fee' => 0,
    ]);

    $kg = app(\App\Services\KgContract::class);
    expect($kg->dispatchedKg($ctx['orderItem']->fresh()))->toBe(3000.0)
        ->and($kg->pendingKg($ctx['orderItem']->fresh()))->toBe(37000.0);

    app(DealerCreditService::class)->recordReturn($dispatch, 75);

    expect($kg->dispatchedKg($ctx['orderItem']->fresh()))->toBe(0.0)
        ->and($kg->pendingKg($ctx['orderItem']->fresh()))->toBe(40000.0)
        ->and((float) $dispatch->fresh()->dispatch_kg)->toBe(3000.0);
});

it('credits a paid trip return to the dealer and leaves the paid bill at zero due', function () {
    $admin = returnAdmin();
    $this->actingAs($admin);
    $ctx = returnSodaLine(50, 10);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01RT5555',
        'driver_contact' => '9876543210',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->first();
    $this->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();
    $this->post(route('weekly-report.trips.mark-paid', [$report, $trip]))->assertRedirect();

    $dispatch = DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->first();
    $note = app(DealerCreditService::class)->recordReturn($dispatch->fresh(), 2);

    expect($note->apply_as)->toBe(\App\Models\CreditNote::TO_WALLET)
        ->and(app(PaymentReceivableService::class)->summarizeTrip($trip->fresh())['balance_due'])->toBe(0.0)
        ->and(app(PaymentReceivableService::class)->summarizeOrderPendingDispatches($ctx['order']->fresh()->dispatches)['total_balance_due'])->toBe(0.0)
        ->and(app(DealerCreditService::class)->freeBalance((int) $ctx['dealer']->id))->toBe(20.0);
});
