<?php

use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Support\ProductUnit;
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

function wrAdmin(array $extraPerms = []): User
{
    $user = User::factory()->create(['status' => 1]);
    $user->assignRole('admin');
    foreach ($extraPerms as $perm) {
        Permission::findOrCreate($perm, 'web');
        $user->givePermissionTo($perm);
    }

    return $user;
}

function wrPendingLine(string $unit = 'Bag', int $qty = 100): array
{
    $brand = BrandManagement::create(['name' => 'WR Brand ' . uniqid(), 'status' => 1]);
    $broker = User::factory()->create(['status' => 1]);
    $broker->assignRole('broker');
    $dealerUser = User::factory()->create(['name' => 'Dealer One', 'status' => 1]);
    $dealerUser->assignRole('dealer');
    $dealer = DealerManagement::create([
        'broker_id'         => $broker->id,
        'brand_id'          => $brand->id,
        'user_id'           => $dealerUser->id,
        'code_no'           => 'D-' . uniqid(),
        'firm_shop_name'    => 'Dealer Firm',
        'firm_shop_address' => 'Addr',
    ]);

    $product = Product::create([
        'name'     => 'Cattle Feed',
        'unit'     => $unit,
        'brand_id' => $brand->id,
        'price'    => 100,
        'status'   => 1,
    ]);

    $order = OrderManagement::create([
        'unique_order_id'    => 'ORD/' . uniqid(),
        'order_date'         => now()->toDateString(),
        'dealer_id'          => $dealer->id,
        'brand_id'           => $brand->id,
        'broker_id'          => $broker->id,
        'delivery_address'   => 'Test Address',
        'status'             => 1,
        'payment_status'     => 'unpaid',
        'total_order_amount' => 1000,
        'grand_total'        => 1000,
    ]);

    $orderItem = OrderItem::create([
        'order_id'    => $order->id,
        'product_id'  => $product->id,
        'qty'         => $qty,
        'unit_price'  => 10,
        'total_price' => $qty * 10,
    ]);

    return compact('brand', 'dealer', 'product', 'order', 'orderItem');
}

it('stores the daily dispatch row id when a row is confirmed', function () {
    $admin = wrAdmin(['add-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 100);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $report = WeeklyReport::create([
        'report_date' => '2026-07-12',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $item = WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 20,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA1234',
        'driver_contact' => '9876543210',
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $dispatch = app(\App\Services\WeeklyReportService::class)->confirmItem($item, ['status' => 0]);

    expect((int) $dispatch->weekly_report_item_id)->toBe((int) $item->id);
    $item->refresh();
    expect((int) $item->dispatch_id)->toBe((int) $dispatch->id)
        ->and($item->status)->toBe(WeeklyReportItem::STATUS_CONFIRMED);
    expect(DispatchManagement::find($dispatch->id))->not->toBeNull();
});

it('reuses existing report when storing the same date again', function () {
    $admin = wrAdmin();

    $this->actingAs($admin)
        ->post(route('weekly-report.store'), [
            'mode' => 'day',
            'report_date' => '2026-07-09',
        ])
        ->assertRedirect();

    expect(WeeklyReport::whereDate('report_date', '2026-07-09')->count())->toBe(1);

    $this->actingAs($admin)
        ->post(route('weekly-report.store'), [
            'mode' => 'day',
            'report_date' => '2026-07-09',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(WeeklyReport::whereDate('report_date', '2026-07-09')->count())->toBe(1);
});

it('creates week shells thursday through wednesday skipping existing', function () {
    $admin = wrAdmin();

    WeeklyReport::create([
        'report_date' => '2026-07-02',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->post(route('weekly-report.store'), [
            'mode' => 'week',
            'week_start' => '2026-07-05',
        ])
        ->assertRedirect();

    $dates = WeeklyReport::orderBy('report_date')->pluck('report_date')->map->toDateString()->all();

    expect($dates)->toContain('2026-07-02', '2026-07-03', '2026-07-08');
    expect(count($dates))->toBe(7);
});

it('converts mixed units for footer totals', function () {
    $admin = wrAdmin();
    $ctx = wrPendingLine('Bag', 100);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 50,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 100,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $report->load('items.product');

    expect($report->totalQuantityInBags())->toBe(100.0);
    expect($report->differenceInBags())->toBe(50.0);
    expect(round($report->calculatedProductionHours(), 4))->toBe(round(50 / 135, 4));
    expect(ProductUnit::toBags(1, 'Ton'))->toBe(1000 / 60);
});

it('leaves retail and excluded products out of the production total', function () {
    $admin = wrAdmin();
    $soda = wrPendingLine('Bag', 40);
    $retail = wrPendingLine('Bag', 25);

    $retail['order']->update(['order_type' => OrderManagement::TYPE_RETAIL]);
    $soda['product']->update(['include_in_production_summary' => 0]);

    $counted = Product::create([
        'name' => 'Counted Feed ' . uniqid(),
        'unit' => 'Bag',
        'brand_id' => $soda['product']->brand_id,
        'price' => 100,
        'status' => 1,
        'include_in_production_summary' => 1,
    ]);
    $countedItem = OrderItem::create([
        'order_id' => $soda['order']->id,
        'product_id' => $counted->id,
        'qty' => 30,
        'unit_price' => 10,
        'total_price' => 300,
    ]);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-11',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    foreach ([
        [$soda, $soda['product']->id, $soda['orderItem']->id, 40],
        [$retail, $retail['product']->id, $retail['orderItem']->id, 25],
        [$soda, $counted->id, $countedItem->id, 30],
    ] as [$ctx, $productId, $orderItemId, $qty]) {
        WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $ctx['order']->id,
            'order_item_id' => $orderItemId,
            'product_id' => $productId,
            'quantity' => $qty,
            'status' => WeeklyReportItem::STATUS_PENDING,
        ]);
    }

    $report->load(['items.product', 'items.order']);

    expect($report->totalQuantityInBags())->toBe(30.0);
    expect($report->differenceInBags())->toBe(30.0);
});

it('keeps difference equal to total when ready stock is zero', function () {
    $admin = wrAdmin();
    $ctx = wrPendingLine('Bag', 100);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 100,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $report->load('items.product');

    expect($report->totalQuantityInBags())->toBe(100.0);
    expect($report->differenceInBags())->toBe(100.0);
    expect(round($report->calculatedProductionHours(), 4))->toBe(round(100 / 135, 4));
});

it('uses stored bags per hour for production hours and persists changes', function () {
    $admin = wrAdmin();
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 100);
    $service = app(\App\Services\WeeklyReportService::class);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-10',
        'already_produced' => 0,
        'bags_per_hour' => 150,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 100,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $report->load('items.product');

    expect($report->bagsPerHour())->toBe(150.0);
    expect(round($report->calculatedProductionHours(), 4))->toBe(round(100 / 150, 4));

    $updated = $service->updateFooter($report->fresh(['items.product']), [
        'already_produced' => 25,
        'bags_per_hour' => 200,
    ]);

    expect((float) $updated->bags_per_hour)->toBe(200.0);
    expect(round($updated->calculatedProductionHours(), 4))->toBe(round(75 / 200, 4));
});

it('allows ready stock greater than total quantity including when total is zero', function () {
    $admin = wrAdmin();
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 100);
    $service = app(\App\Services\WeeklyReportService::class);

    $emptyReport = WeeklyReport::create([
        'report_date' => '2026-07-08',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $updatedEmpty = $service->updateFooter($emptyReport->fresh(['items.product']), [
        'already_produced' => 40,
    ]);

    expect((float) $updatedEmpty->already_produced)->toBe(40.0);
    expect($updatedEmpty->differenceInBags())->toBe(-40.0);
    expect(round($updatedEmpty->calculatedProductionHours(), 4))->toBe(round(-40 / 135, 4));

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 100,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $updated = $service->updateFooter($report->fresh(['items.product']), [
        'already_produced' => 150,
    ]);

    expect((float) $updated->already_produced)->toBe(150.0);
    expect($updated->differenceInBags())->toBe(-50.0);
    expect(round($updated->calculatedProductionHours(), 4))->toBe(round(-50 / 135, 4));
});

it('limits weekly report qty by remaining after other pending reservations', function () {
    $admin = wrAdmin();
    $this->actingAs($admin);

    $ctx = wrPendingLine('Bag', 361);
    $service = app(\App\Services\WeeklyReportService::class);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 100,
    ]);

    expect($service->availableWeeklyQty($ctx['orderItem']->fresh(['dispatches'])))->toBe(261);

    expect(fn () => $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 262,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 261,
    ]);

    expect($service->availableWeeklyQty($ctx['orderItem']->fresh(['dispatches'])))->toBe(0);
});

it('creates multiple pending rows from no_of_entries', function () {
    $admin = wrAdmin();
    $this->actingAs($admin);

    $ctx = wrPendingLine('Bag', 125);
    $service = app(\App\Services\WeeklyReportService::class);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $items = $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 25,
        'no_of_entries' => 5,
    ]);

    expect($items)->toHaveCount(5);
    expect($items->every(fn ($item) => (int) $item->quantity === 25))->toBeTrue();
    expect(WeeklyReportItem::where('weekly_report_id', $report->id)->count())->toBe(5);
    expect($service->availableWeeklyQty($ctx['orderItem']->fresh(['dispatches'])))->toBe(0);
});

it('rejects no_of_entries when qty times entries exceeds remaining', function () {
    $admin = wrAdmin();
    $this->actingAs($admin);

    $ctx = wrPendingLine('Bag', 125);
    $service = app(\App\Services\WeeklyReportService::class);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    expect(fn () => $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 25,
        'no_of_entries' => 6,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(WeeklyReportItem::where('weekly_report_id', $report->id)->count())->toBe(0);
});

it('caps qty update after multi-entry create against remaining bags', function () {
    $admin = wrAdmin(['view-weekly-report', 'edit-weekly-report']);
    $this->actingAs($admin);

    $ctx = wrPendingLine('Bag', 125);
    $service = app(\App\Services\WeeklyReportService::class);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $items = $service->addItem($report, [
        'order_item_id' => $ctx['orderItem']->id,
        'quantity' => 25,
        'no_of_entries' => 5,
    ]);

    $first = $items->first();

    expect(fn () => $service->updateItem($first, [
        'quantity' => 26,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $service->updateItem($first, [
        'quantity' => 25,
    ]);

    expect((int) $first->fresh()->quantity)->toBe(25);
});

it('stores multiple rows via storeItem with no_of_entries', function () {
    $admin = wrAdmin(['view-weekly-report', 'edit-weekly-report']);
    $ctx = wrPendingLine('Bag', 125);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store', $report->id), [
            'order_item_id' => $ctx['orderItem']->id,
            'quantity' => 25,
            'no_of_entries' => 5,
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'count' => 5,
            'message' => '5 rows added.',
        ]);

    expect(WeeklyReportItem::where('weekly_report_id', $report->id)->count())->toBe(5);
});

it('filters pending items by dealer and excludes paid orders', function () {
    $admin = wrAdmin(['view-weekly-report', 'edit-weekly-report']);
    $this->actingAs($admin);

    $ctxA = wrPendingLine('Bag', 100);
    $ctxB = wrPendingLine('Bag', 80);
    $ctxPaid = wrPendingLine('Bag', 50);
    $ctxPaid['order']->update(['payment_status' => 'paid']);

    $service = app(\App\Services\WeeklyReportService::class);

    $forDealerA = $service->searchPendingOrderItems(null, 50, (int) $ctxA['dealer']->id);
    expect(collect($forDealerA)->pluck('order_item_id')->all())
        ->toContain($ctxA['orderItem']->id)
        ->not->toContain($ctxB['orderItem']->id)
        ->not->toContain($ctxPaid['orderItem']->id);

    $this->getJson(route('weekly-report.pendingItems', ['dealer_id' => $ctxB['dealer']->id]))
        ->assertOk()
        ->assertJsonPath('results.0.order_item_id', $ctxB['orderItem']->id);

    $this->getJson(route('weekly-report.pendingItems'))
        ->assertOk()
        ->assertJsonPath('results', []);
});

it('filters planned orders by order type', function () {
    $admin = wrAdmin(['view-weekly-report']);
    $soda = wrPendingLine();
    $retail = wrPendingLine();
    $retail['order']->update([
        'order_type' => OrderManagement::TYPE_RETAIL,
        'party_name' => 'Walk-in Party',
    ]);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-20',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    foreach ([$soda, $retail] as $ctx) {
        WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $ctx['order']->id,
            'order_item_id' => $ctx['orderItem']->id,
            'product_id' => $ctx['product']->id,
            'quantity' => 10,
            'status' => WeeklyReportItem::STATUS_PENDING,
        ]);
    }

    $this->actingAs($admin)
        ->get(route('weekly-report.index', ['date' => '2026-07-20', 'order_type' => 'retail']))
        ->assertOk()
        ->assertSee('Order Type')
        ->assertSee($retail['order']->unique_order_id)
        ->assertDontSee($soda['order']->unique_order_id);

    $this->actingAs($admin)
        ->get(route('weekly-report.index', ['date' => '2026-07-20', 'order_type' => 'soda']))
        ->assertOk()
        ->assertSee($soda['order']->unique_order_id)
        ->assertDontSee($retail['order']->unique_order_id);
});

it('adds a retail daily dispatch row without freight or transport', function () {
    $admin = wrAdmin(['edit-weekly-report', 'add-dispatch']);
    $ctx = wrPendingLine();
    $report = WeeklyReport::create([
        'report_date' => '2026-07-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store-retail', $report), [
            'retail_mode' => 'new',
            'party_name' => 'Walk In',
            'brand_id' => $ctx['brand']->id,
            'order_date' => '2026-07-21',
            'product_id' => $ctx['product']->id,
            'order_qty' => 5,
            'unit_price' => 10,
            'payment_status' => 'partial',
            'payment_type' => 'cash',
            'quantity' => 2,
        ])
        ->assertJsonValidationErrors(['payment_status']);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store-retail', $report), [
            'retail_mode' => 'new',
            'party_name' => 'Walk In',
            'brand_id' => $ctx['brand']->id,
            'order_date' => '2026-07-21',
            'product_id' => $ctx['product']->id,
            'order_qty' => 5,
            'unit_price' => 10,
            'payment_status' => 'paid',
            'payment_type' => 'cash',
            'quantity' => 2,
            'driver_contact' => '9876543210',
            'less_freight_per_qty' => 40,
            'transport_id' => $admin->id,
            'truck_number' => 'GJ01AA0001',
        ])
        ->assertOk();

    $order = OrderManagement::where('party_name', 'Walk In')->first();
    $item = WeeklyReportItem::where('order_id', $order->id)->first();

    expect($order->payment_status)->toBe('paid')
        ->and($order->order_type)->toBe(OrderManagement::TYPE_RETAIL)
        ->and($item->less_freight_per_qty)->toBeNull()
        ->and($item->transport_id)->toBeNull()
        ->and($item->truck_number)->toBeNull();

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.confirm', [$report, $item]), ['status' => 0])
        ->assertOk();

    $this->assertDatabaseHas('dispatch_management', [
        'order_id' => $order->id,
        'transport_id' => null,
        'truck_number' => null,
        'less_freight_per_qty' => null,
    ]);
});

it('loads workspace for today on index', function () {
    $admin = wrAdmin(['view-weekly-report', 'add-weekly-report', 'edit-weekly-report', 'add-dealer']);

    $this->actingAs($admin)
        ->get(route('weekly-report.index'))
        ->assertOk()
        ->assertSee('Daily Dispatch')
        ->assertSee('Dealer')
        ->assertSee('Add Dealer')
        ->assertSee(now()->format('d M Y'));
});

it('redirects legacy show route to workspace date', function () {
    $admin = wrAdmin(['view-weekly-report']);
    $report = WeeklyReport::create([
        'report_date' => '2026-07-11',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('weekly-report.show', $report->id))
        ->assertRedirect(route('weekly-report.index', ['date' => '2026-07-11']));
});

it('allows order number update on confirmed rows', function () {
    $admin = wrAdmin(['view-weekly-report', 'edit-weekly-report']);
    $ctx = wrPendingLine();

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $item = WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 10,
        'status' => WeeklyReportItem::STATUS_CONFIRMED,
    ]);

    $this->actingAs($admin)
        ->put(route('weekly-report.items.update', [$report->id, $item->id]), [
            'sort_order' => 5,
        ])
        ->assertRedirect();

    expect($item->fresh()->sort_order)->toBe(5);
});

it('locks confirmed rows from quantity update', function () {
    $admin = wrAdmin();
    $ctx = wrPendingLine();

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $item = WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 10,
        'status' => WeeklyReportItem::STATUS_CONFIRMED,
    ]);

    $this->actingAs($admin)
        ->put(route('weekly-report.items.update', [$report->id, $item->id]), [
            'quantity' => 20,
        ])
        ->assertSessionHasErrors('item');
});

it('exports weekly report excel with current date filter', function () {
    $admin = wrAdmin();
    $ctx = wrPendingLine();

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 10,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('weekly-report.export', ['date' => '2026-07-09']));

    $response->assertOk();
    $response->assertDownload('daily-dispatch-2026-07-09.xlsx');
});

it('renders weekly report print view with filtered days', function () {
    $admin = wrAdmin();
    $ctx = wrPendingLine();

    $report = WeeklyReport::create([
        'report_date' => '2026-07-09',
        'already_produced' => 5,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 10,
        'status' => WeeklyReportItem::STATUS_CONFIRMED,
    ]);

    $this->actingAs($admin)
        ->get(route('weekly-report.print', ['date' => '2026-07-09', 'auto_print' => 1]))
        ->assertOk()
        ->assertViewIs('weekly_report.print')
        ->assertViewHas('days')
        ->assertViewHas('filters')
        ->assertSee('09 Jul 2026')
        ->assertDontSee('09 Jul 2026 — THURSDAY')
        ->assertSee('Confirmed')
        ->assertSee('Date')
        ->assertSee('Reference')
        ->assertSee('Type')
        ->assertSee('Soda')
        ->assertSee('Production summary')
        ->assertSee('Dispatch quantities');
});

it('exports weekly report using dashboard filter param names', function () {
    $admin = wrAdmin();

    WeeklyReport::create([
        'report_date' => '2026-07-10',
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('weekly-report.export', ['wr_date' => '2026-07-10']))
        ->assertOk()
        ->assertDownload('daily-dispatch-2026-07-10.xlsx');
});

it('stores optional less freight on a daily dispatch row and copies it when confirmed', function () {
    $admin = wrAdmin(['edit-weekly-report', 'add-dispatch']);
    $ctx = wrPendingLine('Bag', 10);
    $ctx['orderItem']->update(['unit_price' => 820, 'total_price' => 8200]);
    $ctx['order']->update(['grand_total' => 8200, 'total_order_amount' => 8200]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $report = WeeklyReport::create([
        'report_date' => '2026-07-12',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store', $report->id), [
            'order_item_id' => $ctx['orderItem']->id,
            'quantity' => 5,
            'less_freight_per_qty' => 50,
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
        ])
        ->assertOk();

    $item = WeeklyReportItem::where('weekly_report_id', $report->id)->first();
    expect((float) $item->less_freight_per_qty)->toBe(50.0);

    $dispatch = app(\App\Services\WeeklyReportService::class)->confirmItem($item->fresh(), ['status' => 0]);

    expect((float) $dispatch->less_freight_per_qty)->toBe(50.0);
    expect(app(\App\Services\PaymentReceivableService::class)->baseAmount($dispatch))->toBe(3850.0);

    $order = $ctx['order']->fresh()->load('items.dispatches');
    expect($order->netAmount())->toBe(7950.0)
        ->and((float) $order->grand_total)->toBe(8200.0);
});

it('rejects daily dispatch less freight above the unit price and an overpaid confirm', function () {
    $admin = wrAdmin(['edit-weekly-report', 'add-dispatch']);
    $ctx = wrPendingLine('Bag', 10);
    $ctx['orderItem']->update(['unit_price' => 820, 'total_price' => 8200]);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-13',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store', $report->id), [
            'order_item_id' => $ctx['orderItem']->id,
            'quantity' => 5,
            'less_freight_per_qty' => 900,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['less_freight_per_qty']);

    expect(WeeklyReportItem::count())->toBe(0);

    $item = WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 5,
        'less_freight_per_qty' => 50,
        'transport_id' => User::factory()->create(['status' => 1])->id,
        'truck_number' => 'GJ01AA1234',
        'driver_contact' => '9876543210',
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    expect(fn () => app(\App\Services\WeeklyReportService::class)->confirmItem($item, [
        'status' => 2,
        'partial_paid_amount' => 4000,
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(DispatchManagement::count())->toBe(0);
});

it('updates a late fee on a daily dispatch row after it is added', function () {
    $admin = wrAdmin(['edit-weekly-report', 'add-dispatch']);
    $ctx = wrPendingLine('Bag', 20);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $source = DispatchManagement::create([
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'no_of_bags' => 2,
        'dispatch_date' => '2026-07-01',
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA0001',
        'driver_contact' => '9876543210',
        'status' => DispatchManagement::STATUS_PAID,
        'accrued_late_fee' => 0,
    ]);

    $report = WeeklyReport::create([
        'report_date' => '2026-07-14',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('weekly-report.items.store', $report->id), [
            'order_item_id' => $ctx['orderItem']->id,
            'quantity' => 4,
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
        ])
        ->assertOk();

    $item = WeeklyReportItem::where('weekly_report_id', $report->id)->first();
    expect((float) $item->accrued_late_fee)->toBe(0.0);

    $this->actingAs($admin)
        ->putJson(route('weekly-report.items.update', [$report->id, $item->id]), [
            'quantity' => 4,
            'accrued_late_fee' => 75,
            'late_fee_dispatch_id' => $source->id,
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
        ])
        ->assertOk();

    $item->refresh();
    expect((float) $item->accrued_late_fee)->toBe(75.0)
        ->and((int) $item->late_fee_dispatch_id)->toBe((int) $source->id);

    $dispatch = app(\App\Services\WeeklyReportService::class)->confirmItem($item, ['status' => 0]);
    expect((float) $dispatch->accrued_late_fee)->toBe(75.0)
        ->and((int) $dispatch->late_fee_dispatch_id)->toBe((int) $source->id)
        ->and($dispatch->late_fee_source)->toBe('manual');
});

it('puts several soda orders on one trip with one freight rate and can mark the trip paid', function () {
    $admin = wrAdmin(['add-dispatch', 'edit-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 100);

    $secondOrder = OrderManagement::create([
        'unique_order_id' => 'ORD/'.uniqid(),
        'order_date' => now()->toDateString(),
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['order']->broker_id,
        'delivery_address' => 'Test Address',
        'status' => 1,
        'payment_status' => 'unpaid',
        'total_order_amount' => 320,
        'grand_total' => 320,
    ]);
    $secondItem = OrderItem::create([
        'order_id' => $secondOrder->id,
        'product_id' => $ctx['product']->id,
        'qty' => 40,
        'unit_price' => 8,
        'total_price' => 320,
    ]);

    $report = WeeklyReport::create([
        'report_date' => '2026-12-01',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'less_freight_per_qty' => 10,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ-23-AB-4410',
        'driver_contact' => '9876543210',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
            ['order_item_id' => $secondItem->id, 'quantity' => 10],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors(['less_freight_per_qty']);

    $billUser = User::factory()->create(['name' => 'Homabhai', 'status' => 1]);
    $billUser->assignRole('dealer');
    $billState = \App\Models\StateManagement::create(['state_name' => 'Gujarat', 'status' => 1]);
    $billCity = \App\Models\CityManagement::create(['state_id' => $billState->id, 'city_name' => 'Dhrrol', 'status' => 1]);
    $billDealer = DealerManagement::create([
        'broker_id' => $ctx['dealer']->broker_id,
        'brand_id' => $ctx['product']->brand_id,
        'user_id' => $billUser->id,
        'city_id' => $billCity->id,
        'code_no' => 'D-BILL-'.uniqid(),
        'firm_shop_name' => 'Homabhai Firm',
        'firm_shop_address' => 'Shop 2',
    ]);

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'less_freight_per_qty' => 2,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ-23-AB-4410',
        'driver_contact' => '9876543210',
        'note' => 'Unload at the side gate',
        'reference' => 'CH-1042',
        'bill_to_dealer_id' => $billDealer->id,
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 80],
            ['order_item_id' => $secondItem->id, 'quantity' => 30],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->first();
    $lines = WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->get();
    expect($trip)->not->toBeNull()
        ->and((float) $trip->less_freight_per_qty)->toBe(2.0)
        ->and($trip->bill_to_name)->toBe('Homabhai')
        ->and($trip->billToText())->toBe('Homabhai, Dhrrol, Shop 2')
        ->and($trip->note)->toBe('Unload at the side gate')
        ->and($trip->reference)->toBe('CH-1042')
        ->and($lines)->toHaveCount(2)
        ->and($lines->every(fn ($line) => $line->note === 'Unload at the side gate' && $line->less_freight_per_qty === null && (float) $line->accrued_late_fee === 0.0))->toBeTrue();

    $this->putJson(route('weekly-report.trips.save', [$report, $trip]), [
        'lines' => $lines->map(fn ($line) => [
            'id' => $line->id,
            'quantity' => $line->quantity,
            'note' => 'Gate 2',
        ])->all(),
        'less_freight_per_qty' => 2,
        'note' => 'Gate 2',
        'reference' => 'CH-2000',
    ])->assertOk();

    $trip->refresh();
    expect($trip->note)->toBe('Gate 2')
        ->and($trip->reference)->toBe('CH-2000')
        ->and(WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->pluck('note')->unique()->all())->toBe(['Gate 2']);

    $this->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    $trip->refresh();
    $summary = app(\App\Services\PaymentReceivableService::class)->summarizeTrip($trip);
    $reportRows = app(\App\Services\DeliveryPendingPaymentsReportService::class)->build();
    $due = collect($reportRows)->flatMap(fn ($section) => $section['rows'])->first();

    expect(DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->where('status', DispatchManagement::STATUS_UNPAID)->count())->toBe(2)
        ->and(DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->whereNotNull('less_freight_per_qty')->count())->toBe(0)
        ->and((int) $trip->status)->toBe(DispatchManagement::STATUS_UNPAID)
        ->and($summary['gross_amount'])->toBe(1040.0)
        ->and($summary['less_freight'])->toBe(220.0)
        ->and($summary['total_receivable'])->toBe(820.0)
        ->and($due['pending_days_items'])->toHaveCount(1)
        ->and($due['pending_days_items'][0]['order_code'])->toBe($trip->displayLabel())
        ->and($due['total_balance_due'])->toBe(820.0);

    $this->post(route('weekly-report.trips.mark-paid', [$report, $trip]))
        ->assertRedirect();

    expect($trip->refresh()->status)->toBe(DispatchManagement::STATUS_PAID)
        ->and(DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->where('status', DispatchManagement::STATUS_PAID)->count())->toBe(2)
        ->and(app(\App\Services\DeliveryPendingPaymentsReportService::class)->build())->toHaveCount(0)
        ->and((int) $ctx['order']->fresh()->items()->first()->pendingQty())->toBe(20)
        ->and((int) $secondItem->fresh()->pendingQty())->toBe(10);
});

it('dispatches several soda orders immediately and marks the whole trip paid', function () {
    $admin = wrAdmin(['add-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 50);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $this->postJson(route('dispatch.trips.store'), [
        'dealer_id' => $ctx['dealer']->id,
        'dispatch_date' => '2026-12-01',
        'less_freight_per_qty' => 1,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ-1',
        'driver_contact' => '9876543210',
        'reference' => 'CH-9',
        'mark_paid' => 1,
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 20],
        ],
    ])->assertOk();

    $dispatch = DispatchManagement::query()->first();
    $trip = DispatchTrip::query()->first();
    expect($dispatch->dispatch_trip_id)->not->toBeNull()
        ->and((int) $trip->status)->toBe(DispatchManagement::STATUS_PAID)
        ->and((float) $trip->less_freight_per_qty)->toBe(1.0)
        ->and($trip->reference)->toBe('CH-9')
        ->and($dispatch->less_freight_per_qty)->toBeNull()
        ->and((float) $dispatch->accrued_late_fee)->toBe(0.0)
        ->and((int) $ctx['orderItem']->fresh()->pendingQty())->toBe(30);
});

it('moves a pending daily dispatch trip to another date and shows the option again after the dispatch is deleted', function () {
    $admin = wrAdmin(['add-dispatch', 'edit-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 40);

    $report = WeeklyReport::create([
        'report_date' => '2026-12-10',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ-12-AB-1001',
        'driver_contact' => '9876543210',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->first();
    $this->get(route('weekly-report.index', ['date' => '2026-12-10']))
        ->assertOk()
        ->assertSee('class="btn btn-outline-secondary change-dispatch-date-btn"', false);

    $this->patch(route('weekly-report.trips.date', [$report, $trip]), [
        'report_date' => '2026-12-18',
    ])->assertRedirect(route('weekly-report.index', ['date' => '2026-12-18']));

    $target = WeeklyReport::query()->whereDate('report_date', '2026-12-18')->first();
    $trip->refresh();
    expect($target)->not->toBeNull()
        ->and((int) $trip->weekly_report_id)->toBe((int) $target->id)
        ->and($trip->dispatch_date->toDateString())->toBe('2026-12-18')
        ->and(WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->value('weekly_report_id'))->toBe($target->id);

    $this->postJson(route('weekly-report.trips.confirm', [$target, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    $this->get(route('weekly-report.index', ['date' => '2026-12-18']))
        ->assertOk()
        ->assertDontSee('class="btn btn-outline-secondary change-dispatch-date-btn"', false);

    $this->patch(route('weekly-report.trips.date', [$target, $trip]), [
        'report_date' => '2026-12-20',
    ])->assertRedirect()
        ->assertSessionHas('error');

    expect($trip->fresh()->dispatch_date->toDateString())->toBe('2026-12-18');

    app(\App\Services\WeeklyReportService::class)->reopenConfirmedTrip($trip->fresh());

    $this->get(route('weekly-report.index', ['date' => '2026-12-18']))
        ->assertOk()
        ->assertSee('class="btn btn-outline-secondary change-dispatch-date-btn"', false);

    $this->patch(route('weekly-report.trips.date', [$target, $trip]), [
        'report_date' => '2026-12-22',
    ])->assertRedirect(route('weekly-report.index', ['date' => '2026-12-22']));

    expect($trip->fresh()->dispatch_date->toDateString())->toBe('2026-12-22');
});

it('adds a late fee on the same overdue trip for a first-time dealer', function () {
    $admin = wrAdmin(['add-dispatch', 'edit-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 40);
    \App\Models\GeneralSetting::updateOrCreate(['key' => 'cash_due_days'], ['value' => '0']);

    $report = WeeklyReport::create([
        'report_date' => now()->toDateString(),
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA1234',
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

    $leadId = (int) DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->min('id');

    $this->patch(route('dispatch.trips.ownLateFee', $trip), [
        'accrued_late_fee' => 150,
    ])->assertRedirect();

    $trip->refresh();
    $summary = app(\App\Services\PaymentReceivableService::class)->summarizeTrip($trip);
    expect((float) $trip->accrued_late_fee)->toBe(150.0)
        ->and((int) $trip->late_fee_dispatch_id)->toBe($leadId)
        ->and($trip->late_fee_source)->toBe('manual')
        ->and($summary['total_receivable'])->toBe(250.0);

    $this->patchJson(route('dispatch.trips.updatePaymentStatus', $trip), [
        'status' => 0,
    ])->assertOk();

    expect((float) $trip->fresh()->accrued_late_fee)->toBe(150.0);

    $trip->update(['status' => DispatchManagement::STATUS_PAID]);
    DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->update(['status' => DispatchManagement::STATUS_PAID]);
    $ids = collect(app(\App\Services\PaymentReceivableService::class)->lateFeeDispatchOptions((int) $ctx['dealer']->id))->pluck('id');
    expect($ids->all())->not->toContain($leadId);
});

it('keeps a late fee that names an earlier paid dispatch', function () {
    $admin = wrAdmin(['add-dispatch', 'edit-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 40);
    \App\Models\GeneralSetting::updateOrCreate(['key' => 'cash_due_days'], ['value' => '0']);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $source = DispatchManagement::create([
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'no_of_bags' => 2,
        'dispatch_date' => now()->subDays(10)->toDateString(),
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA0001',
        'driver_contact' => '9876543210',
        'status' => DispatchManagement::STATUS_PAID,
    ]);

    $report = WeeklyReport::create([
        'report_date' => now()->toDateString(),
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA1234',
        'driver_contact' => '9876543210',
        'accrued_late_fee' => 80,
        'late_fee_dispatch_id' => $source->id,
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->latest('id')->first();
    $this->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    $this->patchJson(route('dispatch.trips.ownLateFee', $trip), [
        'accrued_late_fee' => 200,
    ])->assertStatus(422);

    $trip->refresh();
    expect((float) $trip->accrued_late_fee)->toBe(80.0)
        ->and((int) $trip->late_fee_dispatch_id)->toBe((int) $source->id);
});

it('stores a late fee for this same trip from the dispatch dropdown', function () {
    $admin = wrAdmin(['add-dispatch', 'edit-dispatch']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 40);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $report = WeeklyReport::create([
        'report_date' => now()->toDateString(),
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AA1234',
        'driver_contact' => '9876543210',
        'accrued_late_fee' => 90,
        'late_fee_dispatch_id' => 'self',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
        ],
    ])->assertOk();

    $trip = DispatchTrip::query()->latest('id')->first();
    expect((float) $trip->accrued_late_fee)->toBe(90.0)
        ->and($trip->late_fee_dispatch_id)->toBeNull();

    $this->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    $leadId = (int) DispatchManagement::query()->where('dispatch_trip_id', $trip->id)->min('id');
    expect((int) $trip->fresh()->late_fee_dispatch_id)->toBe($leadId);
});

it('shows a trip note on the trip row and hides it on each trip order', function () {
    $admin = wrAdmin(['view-weekly-report', 'edit-weekly-report', 'add-weekly-report']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 40);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    $this->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'note' => 'Unload at the side gate',
        'lines' => [
            ['order_item_id' => $ctx['orderItem']->id, 'quantity' => 10],
        ],
    ])->assertOk();

    $html = $this->get(route('weekly-report.index', ['date' => '2026-12-21']))
        ->assertOk()
        ->assertSee('Unload at the side gate')
        ->getContent();

    preg_match('/<table[^>]*wr-detail-table[^>]*>.*?<\/table>/s', $html, $detail);

    expect($html)->toContain('trip-note')
        ->and($html)->not->toContain('form-control-sm item-note')
        ->and($detail[0] ?? '')->not->toContain('Unload at the side gate')
        ->and($detail[0] ?? '')->not->toContain('>Note<');
});

it('counts contract kg as bags and keeps the old kg conversion for other products', function () {
    $admin = wrAdmin();
    $bag = wrPendingLine('Bag', 10);
    $kgProduct = Product::create([
        'name' => 'Loose Feed '.uniqid(),
        'unit' => 'KG',
        'brand_id' => $bag['product']->brand_id,
        'price' => 100,
        'status' => 1,
        'include_in_production_summary' => 1,
    ]);
    $contractProduct = Product::create([
        'name' => 'Contract Cake '.uniqid(),
        'unit' => 'KG',
        'brand_id' => $bag['product']->brand_id,
        'price' => 100,
        'status' => 1,
        'include_in_production_summary' => 0,
    ]);
    $kgOrderItem = OrderItem::create([
        'order_id' => $bag['order']->id,
        'product_id' => $kgProduct->id,
        'qty' => 120,
        'unit_price' => 10,
        'total_price' => 1200,
    ]);
    $contractItem = OrderItem::create([
        'order_id' => $bag['order']->id,
        'product_id' => $contractProduct->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 10,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);

    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $bag['order']->id,
        'order_item_id' => $bag['orderItem']->id,
        'product_id' => $bag['product']->id,
        'quantity' => 10,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 2,
        'order_id' => $bag['order']->id,
        'order_item_id' => $kgOrderItem->id,
        'product_id' => $kgProduct->id,
        'quantity' => 120,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 3,
        'order_id' => $bag['order']->id,
        'order_item_id' => $contractItem->id,
        'product_id' => $contractProduct->id,
        'quantity' => 100,
        'bag_kg' => 40,
        'dispatch_kg' => 4000,
        'line_role' => 'sub',
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $report->load(['items.product', 'items.order']);

    expect($report->totalQuantityInBags())->toBe(112.0)
        ->and($report->differenceInBags())->toBe(112.0)
        ->and(round($report->calculatedProductionHours(), 4))->toBe(round(112 / 135, 4));

    $soda = collect($report->dispatchQuantityBreakdown()['soda'])->keyBy('name');
    expect($soda[$contractProduct->name]['qty'])->toBe(100.0)
        ->and($soda[$contractProduct->name]['unit'])->toBe('Bag')
        ->and($soda[$kgProduct->name]['qty'])->toBe(120.0)
        ->and($soda[$kgProduct->name]['unit'])->toBe('KG');
});

it('keeps production hours on the total unless the hours were overridden', function () {
    $admin = wrAdmin(['edit-weekly-report']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 100);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 135,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $this->postJson(route('weekly-report.alreadyProduced', $report), [
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'production_hours' => 1,
    ])->assertOk()
        ->assertJsonPath('hours', 1);

    expect($report->fresh()->production_hours)->toBeNull();

    $this->postJson(route('weekly-report.alreadyProduced', $report), [
        'already_produced' => 0,
        'bags_per_hour' => 135,
        'production_hours' => 4.5,
    ])->assertOk();

    expect((float) $report->fresh()->production_hours)->toBe(4.5)
        ->and($report->fresh()->productionHours())->toBe(4.5);
});

it('recalculates production hours from difference divided by bags per hour', function () {
    $admin = wrAdmin(['edit-weekly-report']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 2660);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 1650,
        'bags_per_hour' => 135,
        'created_by' => $admin->id,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 2660,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $oldAutoHours = round(1010 / 135, 2);

    $this->postJson(route('weekly-report.alreadyProduced', $report), [
        'already_produced' => 1650,
        'bags_per_hour' => 125,
        'production_hours' => $oldAutoHours,
    ])->assertOk()
        ->assertJsonPath('total', 2660)
        ->assertJsonPath('difference', 1010)
        ->assertJsonPath('bags_per_hour', 125)
        ->assertJsonPath('hours', 8.08);

    expect($report->fresh()->production_hours)->toBeNull()
        ->and(round($report->fresh()->productionHours(), 2))->toBe(8.08);
});

it('keeps confirmed contract kg bags in the production total after the row is locked', function () {
    $admin = wrAdmin(['edit-weekly-report']);
    $this->actingAs($admin);
    $ctx = wrPendingLine('Bag', 125);
    $ctx['product']->update(['include_in_production_summary' => 0]);
    $ctx['orderItem']->update(['qty' => 0, 'contract_qty_kg' => 5000]);
    $bagProduct = Product::create([
        'name' => 'Maize Cake '.uniqid(),
        'unit' => 'Bag',
        'brand_id' => $ctx['product']->brand_id,
        'price' => 100,
        'status' => 1,
        'include_in_production_summary' => 1,
    ]);
    $bagOrderItem = OrderItem::create([
        'order_id' => $ctx['order']->id,
        'product_id' => $bagProduct->id,
        'qty' => 2535,
        'unit_price' => 10,
        'total_price' => 25350,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 1650,
        'bags_per_hour' => 125,
        'created_by' => $admin->id,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 1,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $ctx['orderItem']->id,
        'product_id' => $ctx['product']->id,
        'quantity' => 125,
        'bag_kg' => 40,
        'dispatch_kg' => 5000,
        'line_role' => 'sub',
        'status' => WeeklyReportItem::STATUS_CONFIRMED,
    ]);
    WeeklyReportItem::create([
        'weekly_report_id' => $report->id,
        'sort_order' => 2,
        'order_id' => $ctx['order']->id,
        'order_item_id' => $bagOrderItem->id,
        'product_id' => $bagProduct->id,
        'quantity' => 2535,
        'status' => WeeklyReportItem::STATUS_PENDING,
    ]);

    $report->load(['items.product', 'items.order']);

    expect($report->totalQuantityInBags())->toBe(2660.0)
        ->and($report->differenceInBags())->toBe(1010.0)
        ->and(round($report->calculatedProductionHours(), 2))->toBe(8.08);

    $this->get(route('weekly-report.index', ['date' => '2026-12-21']))
        ->assertOk()
        ->assertSee('data-uses-kg="1"', false)
        ->assertSee('data-dispatch-kg="5000.00"', false)
        ->assertSee('data-locked="1"', false);
});
