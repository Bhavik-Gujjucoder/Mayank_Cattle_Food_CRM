<?php

use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['admin', 'broker', 'dealer', 'transporter'] as $roleName) {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    }
});

function kgAdmin(): User
{
    $user = User::factory()->create(['status' => 1]);
    $user->assignRole('admin');
    foreach (['add-order', 'view-order', 'edit-order', 'add-weekly-report', 'view-weekly-report', 'edit-weekly-report', 'add-dispatch'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $user->givePermissionTo($perm);
    }

    return $user;
}

function kgSetup(): array
{
    $brand = BrandManagement::create(['name' => 'KG Brand '.uniqid(), 'status' => 1]);
    $broker = User::factory()->create(['status' => 1]);
    $broker->assignRole('broker');
    $dealerUser = User::factory()->create(['status' => 1]);
    $dealerUser->assignRole('dealer');
    $dealer = DealerManagement::create([
        'broker_id' => $broker->id,
        'brand_id' => $brand->id,
        'user_id' => $dealerUser->id,
        'code_no' => 'D-'.uniqid(),
        'firm_shop_name' => 'KG Firm',
        'firm_shop_address' => 'Addr',
    ]);
    $main = Product::create([
        'name' => 'Cotton Cake',
        'unit' => 'Bag',
        'brand_id' => $brand->id,
        'price' => 1800,
        'status' => 1,
    ]);
    $sub = Product::create([
        'name' => 'Lamin',
        'unit' => 'Bag',
        'brand_id' => $brand->id,
        'price' => 1700,
        'status' => 1,
    ]);
    $plain = Product::create([
        'name' => 'Cattle Feed',
        'unit' => 'Bag',
        'brand_id' => $brand->id,
        'price' => 900,
        'status' => 1,
    ]);

    return compact('brand', 'broker', 'dealer', 'main', 'sub', 'plain');
}

it('keeps the old qty flow when contract kg is blank', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    actingAs($admin)->post(route('order.store'), [
        'unique_order_id' => 'ORD/KG/OLD',
        'broker_id' => $ctx['broker']->id,
        'brand_id' => $ctx['brand']->id,
        'dealer_id' => $ctx['dealer']->id,
        'order_date' => '2026-12-21',
        'delivery_address' => 'Addr',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_id' => [$ctx['plain']->id],
        'qty' => [20],
        'contract_qty_kg' => [''],
        'price' => ['900'],
    ])->assertRedirect(route('order.index'));

    $item = OrderItem::query()->first();
    expect($item->qty)->toBe(20)
        ->and($item->contract_qty_kg)->toBeNull()
        ->and($item->pendingQty())->toBe(20);
});

it('stores optional contract kg on a product and allows qty zero', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    actingAs($admin)->post(route('order.store'), [
        'unique_order_id' => 'ORD/KG/NEW',
        'broker_id' => $ctx['broker']->id,
        'brand_id' => $ctx['brand']->id,
        'dealer_id' => $ctx['dealer']->id,
        'order_date' => '2026-12-21',
        'delivery_address' => 'Addr',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_item_mode' => 'kg',
        'product_id' => [$ctx['main']->id, $ctx['plain']->id],
        'qty' => [0, 0],
        'contract_qty_kg' => ['44000', '10'],
        'price' => ['1800', '900'],
    ])->assertRedirect(route('order.index'));

    $kgItem = OrderItem::query()->where('product_id', $ctx['main']->id)->first();
    $plainItem = OrderItem::query()->where('product_id', $ctx['plain']->id)->first();

    expect((float) $kgItem->contract_qty_kg)->toBe(44000.0)
        ->and($kgItem->qty)->toBe(0)
        ->and((float) $kgItem->total_price)->toBe(79200000.0)
        ->and($plainItem->qty)->toBe(0)
        ->and((float) $plainItem->contract_qty_kg)->toBe(10.0)
        ->and((float) $plainItem->total_price)->toBe(9000.0)
        ->and((float) $kgItem->order->grand_total)->toBe(79209000.0);
});

it('rejects a new soda order that mixes qty and contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    actingAs($admin)->from(route('order.create'))->post(route('order.store'), [
        'unique_order_id' => 'ORD/KG/MIX',
        'broker_id' => $ctx['broker']->id,
        'brand_id' => $ctx['brand']->id,
        'dealer_id' => $ctx['dealer']->id,
        'order_date' => '2026-12-21',
        'delivery_address' => 'Addr',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_id' => [$ctx['main']->id, $ctx['plain']->id],
        'qty' => [0, 10],
        'contract_qty_kg' => ['44000', ''],
        'price' => ['1800', '900'],
    ])->assertRedirect(route('order.create'))
        ->assertSessionHasErrors('product_item_mode');

    expect(OrderManagement::query()->count())->toBe(0);
});

it('dispatches main and sub kg against the same contract', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/DISP',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('broker');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [
            [
                'order_item_id' => $item->id,
                'quantity' => 100,
                'line_role' => 'main',
                'product_id' => $ctx['main']->id,
                'bag_kg' => 45,
                'dispatch_kg' => 4500,
            ],
            [
                'order_item_id' => $item->id,
                'quantity' => 100,
                'line_role' => 'sub',
                'product_id' => $ctx['sub']->id,
                'bag_kg' => 40,
                'dispatch_kg' => 4000,
            ],
        ],
    ])->assertOk();

    $rows = WeeklyReportItem::query()->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[0]->dispatch_kg)->toBe(4500.0)
        ->and((float) $rows[1]->dispatch_kg)->toBe(4000.0)
        ->and($rows[1]->product_id)->toBe($ctx['sub']->id)
        ->and($rows[0]->unit_price)->toBeNull()
        ->and((float) $rows[1]->unit_price)->toBe(1700.0)
        ->and($item->fresh()->remainingKg())->toBe(35500.0);
});

it('blocks dispatch kg above the remaining contract', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/OVER',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 1000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [[
            'order_item_id' => $item->id,
            'quantity' => 30,
            'line_role' => 'main',
            'bag_kg' => 45,
            'dispatch_kg' => 1350,
        ]],
    ])->assertStatus(422);
});

it('exports a contract kg order with kg quantities', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/EXPORT',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1950,
        'total_price' => 0,
    ]);
    DispatchManagement::create([
        'order_id' => $order->id,
        'order_item_id' => $item->id,
        'product_id' => $ctx['main']->id,
        'no_of_bags' => 125,
        'bag_kg' => 40,
        'dispatch_kg' => 5000,
        'line_role' => 'main',
        'dispatch_date' => '2026-12-21',
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'status' => DispatchManagement::STATUS_UNPAID,
    ]);

    $excel = actingAs($admin)->get(route('order.export', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-31',
        'order_type' => 'soda',
    ]));
    $excel->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'kgexp').'.xlsx';
    file_put_contents($path, $excel->streamedContent());
    $text = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0)->toArray())
        ->map(fn ($row) => implode(' ', array_map(fn ($cell) => (string) $cell, $row)))
        ->implode("\n");

    expect($text)->toContain($ctx['main']->name)
        ->and($text)->toContain('125 21-12-2026')
        ->and($text)->toContain('44000 KG')
        ->and($text)->toContain('5000 KG')
        ->and($text)->toContain('39000 KG')
        ->and($text)->toContain('Ordered');

    actingAs($admin)->get(route('order.export-pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-31',
        'order_type' => 'soda',
    ]))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('imports a soda order with optional contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([
        $headings,
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['main']->name, 0, 1950, 44000],
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 0, 900, 10],
    ], null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'kgimp').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
    $file = new \Illuminate\Http\UploadedFile($path, 'soda-orders.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    actingAs($admin)
        ->post(route('order.import'), ['file' => $file, 'order_type' => 'soda'])
        ->assertRedirect(route('order.index'));

    $kgItem = OrderItem::query()->where('product_id', $ctx['main']->id)->first();
    $plainItem = OrderItem::query()->where('product_id', $ctx['plain']->id)->first();

    expect((float) $kgItem->contract_qty_kg)->toBe(44000.0)
        ->and((int) $kgItem->qty)->toBe(0)
        ->and((float) $plainItem->contract_qty_kg)->toBe(10.0)
        ->and((int) $plainItem->qty)->toBe(0);
});

it('rejects a soda import order that mixes qty and contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([
        $headings,
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['main']->name, 0, 1950, 44000],
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 10, 900, ''],
    ], null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'kgimp').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
    $file = new \Illuminate\Http\UploadedFile($path, 'soda-orders.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    actingAs($admin)
        ->from(route('order.index'))
        ->post(route('order.import'), ['file' => $file, 'order_type' => 'soda'])
        ->assertRedirect(route('order.index'));

    expect(OrderManagement::query()->count())->toBe(0);
});

it('rejects a soda import row with qty zero and no contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([
        $headings,
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 0, 900, ''],
    ], null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'kgimp').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
    $file = new \Illuminate\Http\UploadedFile($path, 'soda-orders.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    actingAs($admin)
        ->from(route('order.index'))
        ->post(route('order.import'), ['file' => $file, 'order_type' => 'soda'])
        ->assertRedirect(route('order.index'))
        ->assertSessionHas('error');

    expect(OrderManagement::count())->toBe(0);
});

it('keeps contract kg when a confirmed trip is opened again on daily dispatch', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/REOPEN',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1950,
        'total_price' => 0,
    ]);
    $plain = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 40,
        'unit_price' => 125,
        'total_price' => 5000,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [
            [
                'order_item_id' => $item->id,
                'quantity' => 125,
                'line_role' => 'main',
                'product_id' => $ctx['main']->id,
                'bag_kg' => 40,
                'dispatch_kg' => 5000,
            ],
            [
                'order_item_id' => $plain->id,
                'quantity' => 40,
            ],
        ],
    ])->assertOk();

    $trip = \App\Models\DispatchTrip::query()->first();
    actingAs($admin)->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();

    app(\App\Services\WeeklyReportService::class)->reopenConfirmedTrip($trip->fresh());

    $rows = WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->orderBy('id')->get();
    $kg = $rows->firstWhere('order_item_id', $item->id);
    $bags = $rows->firstWhere('order_item_id', $plain->id);

    expect($kg->status)->toBe(WeeklyReportItem::STATUS_PENDING)
        ->and($kg->line_role)->toBe('main')
        ->and((float) $kg->bag_kg)->toBe(40.0)
        ->and((float) $kg->dispatch_kg)->toBe(5000.0)
        ->and((int) $kg->quantity)->toBe(125)
        ->and($bags->bag_kg)->toBeNull()
        ->and($bags->dispatch_kg)->toBeNull()
        ->and((int) $bags->quantity)->toBe(40);

    actingAs($admin)->get(route('weekly-report.index', ['date' => '2026-12-21']))
        ->assertOk()
        ->assertSee('value="5000"', false)
        ->assertSee('>KG<', false)
        ->assertSee('125 Bag', false)
        ->assertSee('Qty in KG', false)
        ->assertSee('Calculated bags', false)
        ->assertDontSee('soda-main-bags', false)
        ->assertDontSee('soda-main-dispatch', false);
});

it('saves a contract kg trip from the listing without less freight', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/SAVE',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1950,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [[
            'order_item_id' => $item->id,
            'quantity' => 125,
            'line_role' => 'main',
            'product_id' => $ctx['main']->id,
            'bag_kg' => 40,
            'dispatch_kg' => 5000,
        ]],
    ])->assertOk();

    $trip = \App\Models\DispatchTrip::query()->first();
    actingAs($admin)->postJson(route('weekly-report.trips.confirm', [$report, $trip]), [
        'mark_paid' => 0,
        'status' => 0,
    ])->assertOk();
    app(\App\Services\WeeklyReportService::class)->reopenConfirmedTrip($trip->fresh());

    $broken = WeeklyReportItem::query()->where('dispatch_trip_id', $trip->id)->first();
    $broken->update(['line_role' => null, 'bag_kg' => null, 'dispatch_kg' => null]);

    actingAs($admin)->putJson(route('weekly-report.trips.save', [$report, $trip]), [
        'lines' => [[
            'id' => $broken->id,
            'quantity' => 125,
        ]],
        'less_freight_per_qty' => '',
        'accrued_late_fee' => '',
    ])->assertOk();

    $broken->refresh();
    expect((float) $broken->bag_kg)->toBe(40.0)
        ->and((float) $broken->dispatch_kg)->toBe(5000.0)
        ->and($trip->fresh()->less_freight_per_qty)->toBeNull();
});

it('saves a changed contract kg on the listing and leaves a bag row as bags', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/EDIT',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $kgItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1950,
        'total_price' => 0,
    ]);
    $bagItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 40,
        'unit_price' => 125,
        'total_price' => 5000,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [
            [
                'order_item_id' => $kgItem->id,
                'quantity' => 100,
                'line_role' => 'sub',
                'product_id' => $ctx['sub']->id,
                'bag_kg' => 35,
                'dispatch_kg' => 3500,
            ],
            [
                'order_item_id' => $bagItem->id,
                'quantity' => 10,
            ],
        ],
    ])->assertOk();

    $trip = \App\Models\DispatchTrip::query()->first();
    $kgLine = WeeklyReportItem::query()->where('order_item_id', $kgItem->id)->first();
    $bagLine = WeeklyReportItem::query()->where('order_item_id', $bagItem->id)->first();

    actingAs($admin)->get(route('weekly-report.index', ['date' => '2026-12-21']))
        ->assertOk()
        ->assertSee('100 Bag', false)
        ->assertSee('wr-calc-bags', false)
        ->assertSee('Per bag KG', false)
        ->assertSee('item-bag-kg', false);

    actingAs($admin)->putJson(route('weekly-report.trips.save', [$report, $trip]), [
        'lines' => [
            [
                'id' => $kgLine->id,
                'quantity' => 70,
                'bag_kg' => 50,
                'dispatch_kg' => 3500,
            ],
            [
                'id' => $bagLine->id,
                'quantity' => 10,
            ],
        ],
        'less_freight_per_qty' => '',
    ])->assertOk();

    $kgLine->refresh();
    expect((int) $kgLine->quantity)->toBe(70)
        ->and((float) $kgLine->bag_kg)->toBe(50.0)
        ->and((float) $kgLine->dispatch_kg)->toBe(3500.0);

    actingAs($admin)->putJson(route('weekly-report.trips.save', [$report, $trip]), [
        'lines' => [
            [
                'id' => $kgLine->id,
                'quantity' => 70,
                'bag_kg' => 35,
                'dispatch_kg' => 2450,
            ],
            [
                'id' => $bagLine->id,
                'quantity' => 10,
            ],
        ],
        'less_freight_per_qty' => '',
    ])->assertOk();

    $kgLine->refresh();
    $bagLine->refresh();
    expect((int) $kgLine->quantity)->toBe(70)
        ->and((float) $kgLine->bag_kg)->toBe(35.0)
        ->and((float) $kgLine->dispatch_kg)->toBe(2450.0)
        ->and((int) $bagLine->quantity)->toBe(10)
        ->and($bagLine->bag_kg)->toBeNull()
        ->and($bagLine->dispatch_kg)->toBeNull();
});

it('shows contract kg totals and row actions on dispatch history', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    foreach (['edit-dispatch', 'delete-dispatch'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $admin->givePermissionTo($perm);
    }
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/HIST',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $plainItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 350,
        'unit_price' => 125,
        'total_price' => 43750,
    ]);
    DispatchManagement::create([
        'order_id' => $order->id,
        'order_item_id' => $item->id,
        'product_id' => $ctx['sub']->id,
        'no_of_bags' => 125,
        'bag_kg' => 40,
        'dispatch_kg' => 5000,
        'line_role' => 'sub',
        'dispatch_date' => '2026-12-21',
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'status' => DispatchManagement::STATUS_UNPAID,
    ]);
    DispatchManagement::create([
        'order_id' => $order->id,
        'order_item_id' => $plainItem->id,
        'product_id' => $ctx['plain']->id,
        'no_of_bags' => 150,
        'dispatch_date' => '2026-12-21',
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'status' => DispatchManagement::STATUS_UNPAID,
    ]);

    $order->load(['items.dispatches']);

    expect($order->pendingLineItemCount())->toBe(2)
        ->and($order->dispatchPercent())->toBe(27);

    $html = actingAs($admin)
        ->get(route('dispatch.orderHistory', $order))
        ->assertOk()
        ->assertSee('39000 KG')
        ->assertSee('5000 KG')
        ->assertSee('44000 KG')
        ->assertSee('200')
        ->assertSee('150')
        ->assertSee('350')
        ->assertSee('data-qty-label="Sub · 5000 KG · 125 Bag"', false)
        ->assertSee('data-product-name="Lamin"', false)
        ->assertSee('id="editLineRole"', false)
        ->assertSee('id="editBagKg"', false)
        ->assertSee('id="editDispatchKg"', false)
        ->assertSee('Qty in KG', false)
        ->assertSee('Calculated bags', false)
        ->getContent();

    expect($html)->not->toContain('-5000')
        ->and($html)->not->toContain('All done');
});

it('shows all-item listing totals for qty and contract kg orders and mixed for older mixed orders', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    $qtyOrder = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/LIST-QTY',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 18000,
        'grand_total' => 18000,
    ]);
    OrderItem::create([
        'order_id' => $qtyOrder->id,
        'product_id' => $ctx['main']->id,
        'qty' => 10,
        'unit_price' => 1800,
        'total_price' => 18000,
    ]);
    OrderItem::create([
        'order_id' => $qtyOrder->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 5,
        'unit_price' => 900,
        'total_price' => 4500,
    ]);

    $kgOrder = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/LIST-KG',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 80100000,
        'grand_total' => 80100000,
    ]);
    OrderItem::create([
        'order_id' => $kgOrder->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 79200000,
    ]);
    OrderItem::create([
        'order_id' => $kgOrder->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 0,
        'contract_qty_kg' => 1000,
        'unit_price' => 900,
        'total_price' => 900000,
    ]);

    $mixedOrder = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/LIST-MIX',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 79243750,
        'grand_total' => 79243750,
    ]);
    OrderItem::create([
        'order_id' => $mixedOrder->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 79200000,
    ]);
    OrderItem::create([
        'order_id' => $mixedOrder->id,
        'product_id' => $ctx['plain']->id,
        'qty' => 350,
        'unit_price' => 125,
        'total_price' => 43750,
    ]);

    $response = actingAs($admin)
        ->getJson(route('order.index', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ]), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk();

    $rows = collect($response->json('data'))->keyBy('unique_order_id');

    expect($rows['ORD/KG/LIST-QTY']['first_ordered'])->toContain('>15<')
        ->and($rows['ORD/KG/LIST-QTY']['first_pending'])->toContain('>15<')
        ->and($rows['ORD/KG/LIST-KG']['first_ordered'])->toContain('45000 KG')
        ->and($rows['ORD/KG/LIST-KG']['first_pending'])->toContain('45000 KG')
        ->and($rows['ORD/KG/LIST-MIX']['first_ordered'])->toContain('Mixed')
        ->and($rows['ORD/KG/LIST-MIX']['first_pending'])->toContain('Mixed');
});

it('stores a main contract kg line from qty in kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/MAIN-QTY',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => [
            [
                'order_item_id' => $item->id,
                'quantity' => 1,
                'line_role' => 'main',
                'product_id' => $ctx['main']->id,
                'bag_kg' => 40,
                'dispatch_kg' => 5000,
            ],
        ],
    ])->assertOk();

    $row = WeeklyReportItem::query()->first();
    expect((int) $row->quantity)->toBe(125)
        ->and((float) $row->dispatch_kg)->toBe(5000.0)
        ->and($row->line_role)->toBe('main');
});

it('stores a typed sub product price and bills that price', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $ctx['sub']->update(['price' => 0]);
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/SUBPRICE',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'less_freight_per_qty' => 10,
        'lines' => [[
            'order_item_id' => $item->id,
            'quantity' => 100,
            'line_role' => 'sub',
            'product_id' => $ctx['sub']->id,
            'bag_kg' => 40,
            'dispatch_kg' => 4000,
            'unit_price' => 1250,
        ]],
    ])->assertOk();

    $row = WeeklyReportItem::query()->first();
    expect((float) $row->unit_price)->toBe(1250.0)
        ->and(app(\App\Services\KgContract::class)->goodsAmount($row->load(['orderItem', 'product'])))->toBe(5000000.0);

    actingAs($admin)->get(route('weekly-report.index', ['date' => '2026-12-21']))
        ->assertOk()
        ->assertSee('soda-sub-unit-price', false)
        ->assertSee('item-unit-price', false);
});

it('rejects trip less freight above the goods amount', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $order = OrderManagement::create([
        'unique_order_id' => 'ORD/KG/FREIGHT',
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => 0,
        'grand_total' => 0,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => 44000,
        'unit_price' => 1800,
        'total_price' => 0,
    ]);
    $report = WeeklyReport::create([
        'report_date' => '2026-12-21',
        'already_produced' => 0,
        'created_by' => $admin->id,
    ]);
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), [
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'less_freight_per_qty' => 80000,
        'lines' => [[
            'order_item_id' => $item->id,
            'quantity' => 100,
            'line_role' => 'sub',
            'product_id' => $ctx['sub']->id,
            'bag_kg' => 40,
            'dispatch_kg' => 4000,
            'unit_price' => 1250,
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors(['less_freight_per_qty']);

    expect(WeeklyReportItem::count())->toBe(0);
});
