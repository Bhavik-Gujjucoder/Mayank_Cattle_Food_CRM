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
        'price_basis' => ['For', 'To Pay'],
    ])->assertRedirect(route('order.index'));

    $kgItem = OrderItem::query()->where('product_id', $ctx['main']->id)->first();
    $plainItem = OrderItem::query()->where('product_id', $ctx['plain']->id)->first();

    expect((float) $kgItem->contract_qty_kg)->toBe(44000.0)
        ->and($kgItem->qty)->toBe(0)
        ->and((float) $kgItem->total_price)->toBe(79200000.0)
        ->and($kgItem->price_basis)->toBe('For')
        ->and($plainItem->qty)->toBe(0)
        ->and((float) $plainItem->contract_qty_kg)->toBe(10.0)
        ->and((float) $plainItem->total_price)->toBe(9000.0)
        ->and($plainItem->price_basis)->toBe('To Pay')
        ->and((float) $kgItem->order->grand_total)->toBe(79209000.0);
});

it('rejects a contract kg order without price basis', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    actingAs($admin)->from(route('order.create'))->post(route('order.store'), [
        'unique_order_id' => 'ORD/KG/NOBASIS',
        'broker_id' => $ctx['broker']->id,
        'brand_id' => $ctx['brand']->id,
        'dealer_id' => $ctx['dealer']->id,
        'order_date' => '2026-12-21',
        'delivery_address' => 'Addr',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_item_mode' => 'kg',
        'product_id' => [$ctx['main']->id],
        'qty' => [0],
        'contract_qty_kg' => ['44000'],
        'price' => ['1800'],
    ])->assertRedirect(route('order.create'))
        ->assertSessionHasErrors('price_basis.0');

    expect(OrderManagement::query()->count())->toBe(0);
});

it('stores a qty order with a blank price basis', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();

    actingAs($admin)->post(route('order.store'), [
        'unique_order_id' => 'ORD/KG/QTYBASIS',
        'broker_id' => $ctx['broker']->id,
        'brand_id' => $ctx['brand']->id,
        'dealer_id' => $ctx['dealer']->id,
        'order_date' => '2026-12-21',
        'delivery_address' => 'Addr',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_item_mode' => 'qty',
        'product_id' => [$ctx['plain']->id],
        'qty' => [20],
        'price' => ['900'],
        'price_basis' => ['Freight'],
    ])->assertRedirect(route('order.index'));

    expect(OrderItem::query()->first()->price_basis)->toBeNull();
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
        ->and($text)->toContain('Price Basis')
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
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['main']->name, 0, 1950, 'For', 44000],
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 0, 900, 'To Pay', 10],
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
        ->and($kgItem->price_basis)->toBe('For')
        ->and((float) $plainItem->contract_qty_kg)->toBe(10.0)
        ->and((int) $plainItem->qty)->toBe(0)
        ->and($plainItem->price_basis)->toBe('To Pay');
});

it('rejects a contract kg import row without price basis', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([
        $headings,
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['main']->name, 0, 1950, '', 44000],
    ], null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'kgimp').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
    $file = new \Illuminate\Http\UploadedFile($path, 'soda-orders.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    actingAs($admin)
        ->from(route('order.index'))
        ->post(route('order.import'), ['file' => $file, 'order_type' => 'soda'])
        ->assertRedirect(route('order.index'))
        ->assertSessionHas('error');

    expect(OrderManagement::query()->count())->toBe(0);
});

it('rejects a soda import order that mixes qty and contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray([
        $headings,
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['main']->name, 0, 1950, 'For', 44000],
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 10, 900, '', ''],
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
        ['1', '2026-12-21', $ctx['broker']->name, $ctx['brand']->name, $ctx['dealer']->code_no, 'Addr', 'unpaid', 'credit', '', $ctx['plain']->name, 0, 900, '', ''],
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

function kgOrder(array $ctx, float $contractKg, string $number): OrderItem
{
    $order = OrderManagement::create([
        'unique_order_id' => $number,
        'order_date' => '2026-12-21',
        'dealer_id' => $ctx['dealer']->id,
        'brand_id' => $ctx['brand']->id,
        'broker_id' => $ctx['broker']->id,
        'delivery_address' => 'Addr',
        'status' => 1,
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'total_order_amount' => $contractKg * 10,
        'grand_total' => $contractKg * 10,
    ]);

    return OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $ctx['main']->id,
        'qty' => 0,
        'contract_qty_kg' => $contractKg,
        'unit_price' => 10,
        'total_price' => $contractKg * 10,
    ]);
}

function kgTruck(array $ctx, array $lines, array $extra = []): array
{
    $transporter = User::factory()->create(['status' => 1]);
    $transporter->assignRole('transporter');

    return array_merge([
        'dealer_id' => $ctx['dealer']->id,
        'transport_id' => $transporter->id,
        'truck_number' => 'GJ01AB1234',
        'driver_contact' => '9999999999',
        'lines' => $lines,
    ], $extra);
}

function kgSubLine(OrderItem $item, Product $product, float $kg, float $bagKg, array $extra = []): array
{
    return array_merge([
        'order_item_id' => $item->id,
        'quantity' => (int) round($kg / $bagKg),
        'line_role' => 'sub',
        'product_id' => $product->id,
        'bag_kg' => $bagKg,
        'dispatch_kg' => $kg,
        'unit_price' => 10,
    ], $extra);
}

function kgReport(User $admin, string $date = '2026-12-21'): WeeklyReport
{
    return WeeklyReport::create(['report_date' => $date, 'already_produced' => 0, 'created_by' => $admin->id]);
}

it('uses all reserved credit only when the contract kg is finished', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/CREDIT');
    $allocation = \App\Models\OrderCreditAllocation::create([
        'dealer_id' => $ctx['dealer']->id,
        'order_id' => $item->order_id,
        'amount' => 3000,
        'amount_used' => 0,
    ]);
    $report = kgReport($admin);
    $preview = fn (array $lines) => actingAs($admin)
        ->postJson(route('dispatch.tripCreditPreview'), ['lines' => array_map(
            fn ($line) => $line + ['order_id' => $item->order_id, 'unique_order_id' => 'ORD/KG/CREDIT'],
            $lines
        )])->assertOk()->json('rows.0');

    // First truck: 400 of 1000 KG, so the dealer chooses how much credit to use.
    $first = [kgSubLine($item, $ctx['sub'], 400, 40)];
    expect($preview($first))->toMatchArray(['last' => false, 'goods' => 4000, 'max' => 3000, 'amount' => 0]);
    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), kgTruck($ctx, $first, [
        'credit_uses' => [$item->order_id => 500],
    ]))->assertOk();
    expect((float) $allocation->fresh()->amount_used)->toBe(500.0);

    // Second truck finishes the contract with two sub products, so the rest is used.
    $second = [kgSubLine($item, $ctx['sub'], 200, 40), kgSubLine($item, $ctx['plain'], 400, 50)];
    expect($preview($second))->toMatchArray(['last' => true, 'goods' => 6000, 'amount' => 2500]);
    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), kgTruck($ctx, $second))->assertOk();
    expect((float) $allocation->fresh()->amount_used)->toBe(3000.0);
});

function kgDispatchAdmin(): User
{
    $admin = kgAdmin();
    foreach (['view-dispatch', 'edit-dispatch', 'delete-dispatch', 'delete-weekly-report', 'confirm-weekly-report'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $admin->givePermissionTo($perm);
    }

    return $admin;
}

it('checks several sub products together against the remaining contract kg', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/MULTI');
    $report = kgReport($admin);
    $url = route('weekly-report.trips.store', $report);

    // Each fits alone, but 600 + 500 is more than 1000.
    actingAs($admin)->postJson($url, kgTruck($ctx, [
        kgSubLine($item, $ctx['sub'], 600, 40),
        kgSubLine($item, $ctx['plain'], 500, 50),
    ]))->assertStatus(422)->assertJsonValidationErrors('lines.1.dispatch_kg');

    // The same sub product twice.
    actingAs($admin)->postJson($url, kgTruck($ctx, [
        kgSubLine($item, $ctx['sub'], 200, 40),
        kgSubLine($item, $ctx['sub'], 100, 50),
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');
    // The main product is not its own sub product.
    actingAs($admin)->postJson($url, kgTruck($ctx, [kgSubLine($item, $ctx['main'], 200, 40)]))
        ->assertStatus(422)->assertJsonValidationErrors('lines.0.product_id');
    expect(WeeklyReportItem::count())->toBe(0);

    actingAs($admin)->postJson($url, kgTruck($ctx, [
        kgSubLine($item, $ctx['sub'], 400, 40, ['unit_price' => 12]),
        kgSubLine($item, $ctx['plain'], 300, 50, ['unit_price' => 9]),
    ]))->assertOk();

    $rows = WeeklyReportItem::query()->orderBy('id')->get();
    expect($rows->pluck('quantity')->all())->toBe([10, 6])
        ->and($rows->map(fn ($row) => (float) $row->unit_price)->all())->toBe([12.0, 9.0])
        ->and($item->fresh()->remainingKg())->toBe(300.0);

    // The trip still offers this order, without the sub products already on it.
    $page = actingAs($admin)->get(route('weekly-report.index', ['date' => '2026-12-21']))->assertOk()->getContent();
    expect($page)->toContain("data-exclude-ids='[]'")
        ->toContain("data-sub-products='".json_encode([$item->id => [$ctx['sub']->id, $ctx['plain']->id]])."'");
});

it('adds another sub product to a saved trip and moves kg between sub products', function () {
    $ctx = kgSetup();
    $admin = kgAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/EDIT');
    $report = kgReport($admin);
    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), kgTruck($ctx, [
        kgSubLine($item, $ctx['sub'], 600, 40),
    ]))->assertOk();
    $trip = \App\Models\DispatchTrip::query()->first();
    $add = fn (array $line) => actingAs($admin)->postJson(route('weekly-report.trips.lines.store', [$report, $trip]), ['lines' => [$line]]);

    $add(kgSubLine($item, $ctx['sub'], 40, 40))->assertStatus(422);
    $add(kgSubLine($item, $ctx['plain'], 450, 50))->assertStatus(422);
    $add(kgSubLine($item, $ctx['plain'], 400, 50))->assertOk();
    [$first, $second] = WeeklyReportItem::query()->orderBy('id')->get()->all();
    $save = fn (int $firstBags, int $secondBags) => actingAs($admin)->putJson(route('weekly-report.trips.save', [$report, $trip]), ['lines' => [
        ['id' => $first->id, 'quantity' => $firstBags, 'bag_kg' => 40, 'unit_price' => 10],
        ['id' => $second->id, 'quantity' => $secondBags, 'bag_kg' => 50, 'unit_price' => 10],
    ]]);

    // The contract is full. 200 KG moves from the second line to the first.
    $save(20, 4)->assertOk();
    expect((float) $first->fresh()->dispatch_kg)->toBe(800.0)
        ->and((float) $second->fresh()->dispatch_kg)->toBe(200.0);

    // A total above the contract is still blocked and changes nothing.
    $save(20, 5)->assertStatus(422);
    expect((float) $second->fresh()->dispatch_kg)->toBe(200.0);
});

it('confirms, returns, reopens and deletes a trip with several sub products', function () {
    $ctx = kgSetup();
    $admin = kgDispatchAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/LIFE');
    $report = kgReport($admin);
    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), kgTruck($ctx, [
        kgSubLine($item, $ctx['sub'], 400, 40, ['unit_price' => 12]),
        kgSubLine($item, $ctx['plain'], 300, 50, ['unit_price' => 9]),
    ]))->assertOk();
    $trip = \App\Models\DispatchTrip::query()->first();
    $confirm = fn () => actingAs($admin)
        ->postJson(route('weekly-report.trips.confirm', [$report, $trip]), ['mark_paid' => 0, 'status' => 0])->assertOk();
    $summary = fn () => app(\App\Services\PaymentReceivableService::class)->summarizeTrip($trip->fresh());

    $confirm();
    $dispatches = DispatchManagement::query()->orderBy('id')->get();
    expect($dispatches->pluck('product_id')->all())->toBe([$ctx['sub']->id, $ctx['plain']->id])
        ->and($summary()['balance_due'])->toEqual(400 * 12 + 300 * 9)
        ->and($item->fresh()->remainingKg())->toBe(300.0);

    // Both sub products are named in the dispatch listing.
    $listing = actingAs($admin)->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    expect($listing->json('data.0.product_name'))->toBe('Cotton Cake (Sub: Lamin, Cattle Feed)');

    $file = actingAs($admin)->get(route('dispatch.export'))->assertOk()->baseResponse->getFile()->getPathname();
    $cells = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0)->toArray())->flatten()->map(fn ($cell) => (string) $cell);
    expect($cells->contains('Sub · Lamin (Main: Cotton Cake)'))->toBeTrue()
        ->and($cells->contains('Sub · Cattle Feed (Main: Cotton Cake)'))->toBeTrue()
        ->and($cells->contains('Price Basis'))->toBeTrue();
    foreach ([route('dispatch.trips.lines', $trip), route('dispatch.rowDetail', $dispatches[0])] as $url) {
        expect(actingAs($admin)->getJson($url)->assertOk()->json('html'))->toContain('Lamin')->toContain('Cattle Feed');
    }

    // A return belongs to its own sub product: 2 bags of 50 KG at 9.
    actingAs($admin)->post(route('dispatch.returns.store', $dispatches[1]), ['bags' => 2])->assertRedirect();
    expect($summary()['balance_due'])->toEqual(400 * 12 + 300 * 9 - 900)
        ->and($item->fresh()->remainingKg())->toBe(400.0);
    \App\Models\DealerCreditLedger::query()->delete();
    \App\Models\CreditNote::query()->delete();

    // Removing one dispatch opens the whole trip again on Daily Dispatch.
    actingAs($admin)->delete(route('dispatch.destroy', $dispatches[0]), ['delete_mode' => 'line'])->assertRedirect();
    $open = WeeklyReportItem::query()->where('status', WeeklyReportItem::STATUS_PENDING)->orderBy('product_id')->get();
    expect(DispatchManagement::count())->toBe(0)
        ->and($open->map(fn ($row) => [$row->product_id, $row->line_role, (float) $row->dispatch_kg, (float) $row->bag_kg, (float) $row->unit_price])->all())
        ->toBe([[$ctx['sub']->id, 'sub', 400.0, 40.0, 12.0], [$ctx['plain']->id, 'sub', 300.0, 50.0, 9.0]]);

    // Confirm again, then delete the whole trip from Dispatch.
    $confirm();
    actingAs($admin)->delete(route('dispatch.destroy', DispatchManagement::query()->first()))->assertRedirect();
    expect(DispatchManagement::count())->toBe(0)
        ->and(WeeklyReportItem::query()->where('status', WeeklyReportItem::STATUS_PENDING)->count())->toBe(2);

    // Delete one sub product, then the rest.
    app(\App\Services\WeeklyReportService::class)->deleteItem(WeeklyReportItem::query()->orderByDesc('id')->first());
    expect(WeeklyReportItem::count())->toBe(1);
    app(\App\Services\WeeklyReportService::class)->deleteTrip($trip->fresh());
    expect(WeeklyReportItem::count())->toBe(0)
        ->and($item->fresh()->remainingKg())->toBe(1000.0);
});

it('adds several sub products from the add dispatch form as one trip', function () {
    $ctx = kgSetup();
    $admin = kgDispatchAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/FORM');
    $form = array_merge(kgTruck($ctx, []), [
        'order_id' => $item->order_id,
        'order_item_id' => $item->id,
        'line_role' => 'sub',
        'product_id' => $ctx['sub']->id,
        'unit_price' => 12,
        'bag_kg' => 40,
        'dispatch_kg' => 400,
        'no_of_bags' => 10,
        'dispatch_date' => '2026-12-22',
        'less_freight_per_qty' => 5,
        'status' => 0,
    ]);
    $extra = fn (Product $product, float $kg, float $bagKg = 50) => ['product_id' => $product->id, 'unit_price' => 9, 'bag_kg' => $bagKg, 'dispatch_kg' => $kg];
    $post = fn (array $data) => actingAs($admin)->postJson(route('dispatch.store'), $data + $form);

    $post(['extra_lines' => [$extra($ctx['plain'], 650)]])->assertStatus(422)->assertJsonValidationErrors('extra_lines');
    $post(['extra_lines' => [$extra($ctx['sub'], 100)]])->assertStatus(422);
    $post(['extra_lines' => [$extra($ctx['plain'], 120)]])->assertStatus(422)->assertJsonValidationErrors('extra_lines');
    $post(['dispatch_kg' => 1200, 'no_of_bags' => 30, 'extra_lines' => [$extra($ctx['plain'], 100)]])
        ->assertStatus(422)->assertJsonValidationErrors('dispatch_kg');
    expect(DispatchManagement::count())->toBe(0)->and(\App\Models\DispatchTrip::count())->toBe(0);

    $post(['extra_lines' => [3 => $extra($ctx['plain'], 300)]])->assertOk();
    $rows = DispatchManagement::query()->orderBy('id')->get();
    $trip = \App\Models\DispatchTrip::query()->sole();
    expect($rows->pluck('dispatch_trip_id')->unique()->all())->toBe([$trip->id])
        ->and($rows->pluck('no_of_bags')->all())->toBe([10, 6])
        ->and($rows->map(fn ($row) => (float) $row->unit_price)->all())->toBe([12.0, 9.0])
        ->and($trip->dispatch_date->toDateString())->toBe('2026-12-22')
        ->and(app(\App\Services\PaymentReceivableService::class)->summarizeTrip($trip)['balance_due'])->toEqual(400 * 12 + 300 * 9 - 16 * 5)
        ->and($item->fresh()->remainingKg())->toBe(300.0);

    actingAs($admin)->get(route('dispatch.orderHistory', $item->order_id))->assertOk()
        ->assertSee('id="dispatchExtraSubs"', false)
        ->assertSee('Remaining: 300 KG');

    // Editing keeps a typed price when none is posted, and saves a new one.
    $edit = ['no_of_bags' => 10, 'line_role' => 'sub', 'product_id' => $ctx['sub']->id, 'bag_kg' => 40, 'dispatch_kg' => 400] + $form;
    unset($edit['unit_price'], $edit['less_freight_per_qty']);
    actingAs($admin)->put(route('dispatch.update', $rows[0]), $edit)->assertSessionHasNoErrors();
    expect((float) $rows[0]->fresh()->unit_price)->toBe(12.0);
    actingAs($admin)->put(route('dispatch.update', $rows[0]), ['unit_price' => 13] + $edit)->assertSessionHasNoErrors();
    expect((float) $rows[0]->fresh()->unit_price)->toBe(13.0);
    actingAs($admin)->put(route('dispatch.update', $rows[0]), ['dispatch_kg' => 720, 'no_of_bags' => 18] + $edit)->assertSessionHasErrors('dispatch_kg');
});

it('offers a contract kg order in the dashboard dispatch form until its kg is finished', function () {
    $ctx = kgSetup();
    $admin = kgDispatchAdmin();
    $item = kgOrder($ctx, 1000, 'ORD/KG/DASH');
    $offered = fn () => collect(actingAs($admin)->getJson(route('dashboard.data.dispatch-form-orders'))->assertOk()->json('orders'))->pluck('id')->all();
    $send = fn (float $kg) => actingAs($admin)->postJson(route('dispatch.store'), array_merge(kgTruck($ctx, []), [
        'order_id' => $item->order_id, 'order_item_id' => $item->id, 'line_role' => 'main', 'product_id' => $ctx['main']->id,
        'bag_kg' => 50, 'dispatch_kg' => $kg, 'no_of_bags' => $kg / 50, 'dispatch_date' => '2026-12-22', 'status' => 0,
    ]))->assertOk();

    expect($offered())->toBe([$item->order_id]);
    $send(600);
    expect($offered())->toBe([$item->order_id]);
    $send(400);
    expect($offered())->toBe([]);
});

it('shows the main product as a reference beside a sub product', function () {
    $ctx = kgSetup();
    $admin = kgDispatchAdmin();
    $subItem = kgOrder($ctx, 1000, 'ORD/KG/REF1');
    $mainItem = kgOrder($ctx, 1000, 'ORD/KG/REF2');
    $report = kgReport($admin);
    actingAs($admin)->postJson(route('weekly-report.trips.store', $report), kgTruck($ctx, [
        kgSubLine($subItem, $ctx['sub'], 400, 40),
        kgSubLine($mainItem, $ctx['main'], 300, 50, ['line_role' => 'main']),
    ]))->assertOk();
    $trip = \App\Models\DispatchTrip::query()->first();
    $period = ['date' => '2026-12-21'];
    // Only the sub product line carries the reference.
    $once = fn (string $html) => expect(substr_count($html, 'main-product-reference">Main: Cotton Cake<'))->toBe(1);

    $page = actingAs($admin)->get(route('weekly-report.index', $period))->assertOk()->getContent();
    $once($page);
    expect(html_entity_decode($page))->toContain('Sub \u00b7 Lamin (Main: Cotton Cake)');
    $once(actingAs($admin)->get(route('weekly-report.print', $period))->assertOk()->getContent());

    $file = actingAs($admin)->get(route('weekly-report.export', $period))->assertOk()->baseResponse->getFile()->getPathname();
    $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
    foreach ([0, 1] as $sheet) {
        $cells = collect($book->getSheet($sheet)->toArray())->flatten()->map(fn ($cell) => (string) $cell);
        expect($cells->contains('Sub · Lamin (Main: Cotton Cake)'))->toBeTrue()
            ->and($cells->contains('Cotton Cake'))->toBeTrue()
            ->and($cells->contains('Price Basis'))->toBeTrue();
    }

    actingAs($admin)->postJson(route('weekly-report.trips.confirm', [$report, $trip]), ['mark_paid' => 0, 'status' => 0])->assertOk();
    $dispatch = DispatchManagement::query()->where('line_role', 'sub')->first();
    $once(actingAs($admin)->get(route('dispatch.orderHistory', $subItem->order_id))->assertOk()->getContent());
    foreach ([route('dispatch.trips.lines', $trip), route('dispatch.rowDetail', $dispatch)] as $url) {
        $once(actingAs($admin)->getJson($url)->assertOk()->json('html'));
    }
    expect(actingAs($admin)->get(route('dispatch.orderHistory', $mainItem->order_id))->assertOk()->getContent())
        ->not->toContain('main-product-reference">');
});
