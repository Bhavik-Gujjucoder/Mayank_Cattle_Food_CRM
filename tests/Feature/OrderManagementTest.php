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
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

// ─────────────────────────────────────────────
//  Helpers
// ─────────────────────────────────────────────

function ordGrant(User $user, array $permissionNames): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ($permissionNames as $name) {
        Permission::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['type' => 'test']
        );
    }

    $user->givePermissionTo($permissionNames);

    return $user;
}

function ordActor(array $perms = []): User
{
    $user = User::factory()->create(['status' => 1]);
    $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $user->assignRole($role);
    if (! empty($perms)) {
        ordGrant($user, $perms);
    }

    return $user;
}

function mkOrdBrand(array $attrs = []): BrandManagement
{
    return BrandManagement::create(array_merge(['name' => 'Brand '.uniqid(), 'status' => 1], $attrs));
}

function mkOrdProduct(int $brandId, array $attrs = []): Product
{
    return Product::create(array_merge([
        'name' => 'Product '.uniqid(),
        'brand_id' => $brandId,
        'unit' => 'Bag',
        'price' => 100.00,
        'status' => 1,
    ], $attrs));
}

function mkOrdBroker(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['status' => 1], $attrs));
    $role = Role::firstOrCreate(['name' => 'broker', 'guard_name' => 'web']);
    $user->assignRole($role);

    return $user;
}

function mkOrdDealerUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['status' => 1], $attrs));
    $role = Role::firstOrCreate(['name' => 'dealer', 'guard_name' => 'web']);
    $user->assignRole($role);

    return $user;
}

function mkOrdDealer(int $brokerId, int $brandId, ?int $userId = null, array $attrs = []): DealerManagement
{
    return DealerManagement::create(array_merge([
        'broker_id' => $brokerId,
        'brand_id' => $brandId,
        'user_id' => $userId,
        'code_no' => 'D-'.uniqid(),
        'firm_shop_name' => 'Firm '.uniqid(),
        'firm_shop_address' => 'Test Address',
    ], $attrs));
}

function mkOrder(int $brokerId, int $brandId, int $dealerId, array $attrs = []): OrderManagement
{
    return OrderManagement::create(array_merge([
        'unique_order_id' => 'ORD/'.uniqid(),
        'broker_id' => $brokerId,
        'brand_id' => $brandId,
        'dealer_id' => $dealerId,
        'order_date' => '2026-01-01',
        'delivery_address' => 'Test Delivery Address',
        'payment_status' => 'unpaid',
        'total_order_amount' => 1000.00,
        'grand_total' => 1000.00,
        'status' => 1,
    ], $attrs));
}

function sodaWorkbook($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
{
    return \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
}

function sodaSheetText(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): string
{
    return collect($sheet->toArray())
        ->map(fn ($row) => implode(' ', array_map(fn ($cell) => (string) $cell, $row)))
        ->implode("\n");
}

function mkOrderItem(int $orderId, int $productId, array $attrs = []): OrderItem
{
    return OrderItem::create(array_merge([
        'order_id' => $orderId,
        'product_id' => $productId,
        'qty' => 10,
        'unit_price' => 100.00,
        'total_price' => 1000.00,
    ], $attrs));
}

function ordPayload(int $brokerId, int $brandId, int $dealerId, int $productId, array $overrides = []): array
{
    return array_merge([
        'unique_order_id' => 'ORD/'.uniqid(),
        'broker_id' => $brokerId,
        'brand_id' => $brandId,
        'dealer_id' => $dealerId,
        'order_date' => '2026-01-01',
        'delivery_address' => 'Test Delivery Address',
        'payment_status' => 'unpaid',
        'payment_type' => 'cash',
        'product_id' => [$productId],
        'qty' => [10],
        'price' => ['100.00'],
    ], $overrides);
}

// ─────────────────────────────────────────────

beforeEach(function () {
    foreach (['super admin', 'admin', 'broker', 'dealer'] as $r) {
        Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
    }
    $now = now();
    foreach ([
        'cash_due_days' => '',
        'cash_due_amount' => '',
        'credit_due_days' => '',
        'credit_due_amount' => '',
    ] as $key => $value) {
        DB::table('general_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => $now, 'updated_at' => $now]
        );
    }
});

// ─────────────────────────────────────────────

describe('access-control', function () {
    it('redirects unauthenticated user from order index', function () {
        get(route('order.index'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order create', function () {
        get(route('order.create'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order store', function () {
        post(route('order.store'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order destroy', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        delete(route('order.destroy', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order show', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        get(route('order.show', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order edit', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        get(route('order.edit', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        put(route('order.update', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order bulkDelete', function () {
        post(route('order.bulkDelete'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order deleteCheck', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        get(route('order.deleteCheck', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order dispatchCheck', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        get(route('order.dispatchCheck', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order listItemsDetail', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        get(route('order.listItemsDetail', $order))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from order lastItemPrice', function () {
        get(route('order.lastItemPrice'))->assertRedirect(route('login'));
    });

    it('returns 403 when user lacks view-order on show', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = User::factory()->create(['status' => 1]);
        actingAs($actor)->get(route('order.show', $order))->assertForbidden();
    });

    it('returns 403 when user lacks view-order on index', function () {
        $actor = User::factory()->create(['status' => 1]);
        actingAs($actor)->get(route('order.index'))->assertForbidden();
    });

    it('returns 403 when user lacks add-order on store', function () {
        $actor = ordActor(); // no extra perms beyond admin role
        actingAs($actor)->post(route('order.store'))->assertForbidden();
    });

    it('returns 403 when user lacks add-order on create view', function () {
        $actor = ordActor(['view-order']);
        actingAs($actor)->get(route('order.create'))->assertForbidden();
    });

    it('returns 403 when user lacks edit-order on edit view', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order']);
        actingAs($actor)->get(route('order.edit', $order))->assertForbidden();
    });

    it('returns 403 when user lacks edit-order on update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order']);
        actingAs($actor)->put(route('order.update', $order))->assertForbidden();
    });

    it('returns 403 when user lacks delete-order on destroy', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order', 'edit-order']);
        actingAs($actor)->delete(route('order.destroy', $order))->assertForbidden();
    });

    it('returns 403 when user lacks delete-order on bulkDelete', function () {
        $actor = ordActor(['view-order']);
        actingAs($actor)->post(route('order.bulkDelete'))->assertForbidden();
    });

    it('returns 403 when user lacks view-order on listItemsDetail', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['edit-order']);
        actingAs($actor)->get(route('order.listItemsDetail', $order))->assertForbidden();
    });

    it('deleteCheck accessible to any authenticated user with access to the order', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order']);

        actingAs($actor)->getJson(route('order.deleteCheck', $order))->assertOk();
    });

    it('dispatchCheck accessible to any authenticated user with access to the order', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order']);

        actingAs($actor)->getJson(route('order.dispatchCheck', $order))->assertOk();
    });
});

// ─────────────────────────────────────────────

describe('index', function () {
    it('returns order index view', function () {
        $actor = ordActor(['view-order']);
        actingAs($actor)
            ->get(route('order.index'))
            ->assertOk()
            ->assertViewIs('order_management.index')
            ->assertViewHas('brokers')
            ->assertViewHas('brands')
            ->assertViewHas('dealers')
            ->assertSee('Total number of bags')
            ->assertSee('Total number of dispatch bags')
            ->assertSee('Total number of pending bags')
            ->assertSee('Total number of kgs')
            ->assertSee('Total number of dispatch kgs')
            ->assertSee('Total number of pending kgs')
            ->assertSee('id="orderCardQty"', false)
            ->assertSee('id="orderCardKg"', false)
            ->assertSee('>QTY</label>', false)
            ->assertSee('>Contract KG</label>', false)
            ->assertSee('order-card-kg', false)
            ->assertSee('order-card-section', false)
            ->assertSee('All Products')
            ->assertDontSee('Full Export')
            ->assertSee('Export Excel');
    });

    it('returns DataTables JSON on AJAX request', function () {
        $actor = ordActor(['view-order']);
        actingAs($actor)
            ->getJson(route('order.index').'?draw=1&search[value]=&search[regex]=false', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
    });

    it('AJAX returns order records', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order']);
        mkOrder($broker->id, $brand->id, $dealer->id);

        $response = actingAs($actor)
            ->getJson(route('order.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX filters orders by brand_id', function () {
        $brand1 = mkOrdBrand();
        $brand2 = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer1 = mkOrdDealer($broker->id, $brand1->id);
        $dealer2 = mkOrdDealer($broker->id, $brand2->id);
        $actor = ordActor(['view-order']);
        mkOrder($broker->id, $brand1->id, $dealer1->id);
        mkOrder($broker->id, $brand2->id, $dealer2->id);

        $response = actingAs($actor)
            ->getJson(route('order.index')."?brand_id={$brand1->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX filters orders by an active product', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $active = mkOrdProduct($brand->id, ['name' => 'Active Feed', 'status' => 1]);
        $other = mkOrdProduct($brand->id, ['name' => 'Other Feed', 'status' => 1]);
        $inactive = mkOrdProduct($brand->id, ['name' => 'Inactive Feed', 'status' => 0]);
        $actor = ordActor(['view-order']);

        $withActive = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($withActive->id, $active->id);
        $withOther = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($withOther->id, $other->id);
        $withInactive = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($withInactive->id, $inactive->id);

        $response = actingAs($actor)
            ->getJson(route('order.index')."?product_id={$active->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1)
            ->and($response->json('data.0.unique_order_id'))->toBe($withActive->unique_order_id);

        $ignored = actingAs($actor)
            ->getJson(route('order.index')."?product_id={$inactive->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($ignored->json('recordsTotal'))->toBe(3);
    });

    it('exports the filtered soda order workbook and keeps full export unfiltered', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id, ['name' => 'Filter Feed']);
        $other = mkOrdProduct($brand->id, ['name' => 'Other Feed']);
        $actor = ordActor(['view-order']);

        $match = mkOrder($broker->id, $brand->id, $dealer->id, [
            'unique_order_id' => 'ORD/MATCH',
            'order_date' => '2026-01-15',
        ]);
        mkOrderItem($match->id, $product->id, ['qty' => 10]);

        $skip = mkOrder($broker->id, $brand->id, $dealer->id, [
            'unique_order_id' => 'ORD/SKIP',
            'order_date' => '2026-03-01',
        ]);
        mkOrderItem($skip->id, $other->id, ['qty' => 4]);

        $filtered = actingAs($actor)->get(route('order.export', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
            'product_id' => $product->id,
        ]));
        $filtered->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $filteredBook = sodaWorkbook($filtered);
        expect($filteredBook->getSheetCount())->toBe(1);
        $filteredSheet = $filteredBook->getSheet(0);
        $filteredText = sodaSheetText($filteredSheet);
        $rows = collect($filteredSheet->toArray());
        $bagRow = $rows->first(fn ($row) => ($row[0] ?? '') === 'Total number of bags');
        $dispatchedRow = $rows->first(fn ($row) => ($row[0] ?? '') === 'Total number of dispatch bags');
        expect($bagRow)->not->toBeNull()
            ->and($bagRow[1])->not->toBeNull()
            ->and((int) $bagRow[1])->toBe(10)
            ->and($dispatchedRow[1])->not->toBeNull()
            ->and((int) $dispatchedRow[1])->toBe(0)
            ->and($filteredText)->toContain('ORD/MATCH')
            ->and(str_contains($filteredText, 'ORD/SKIP'))->toBeFalse();

        actingAs($actor)
            ->get(route('order.export', ['date_from' => '2099-01-01']))
            ->assertRedirect()
            ->assertSessionHas('error');

        $full = actingAs($actor)->get(route('order.export-full', [
            'date_from' => '2099-01-01',
            'product_id' => $product->id,
        ]));
        $full->assertOk();
        $fullBook = sodaWorkbook($full);
        $fullSheet = $fullBook->getSheet(0);
        $fullText = sodaSheetText($fullSheet);
        $fullBags = collect($fullSheet->toArray())->first(fn ($row) => ($row[0] ?? '') === 'Total number of bags');
        expect($fullBook->getSheetCount())->toBe(1)
            ->and($fullText)->toContain('ORD/MATCH')
            ->and($fullText)->toContain('ORD/SKIP')
            ->and((int) $fullBags[1])->toBe(14);
    });

    it('downloads filtered and full soda order pdfs', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['view-order']);
        $order = mkOrder($broker->id, $brand->id, $dealer->id, ['order_date' => '2026-01-15']);
        mkOrderItem($order->id, $product->id);

        actingAs($actor)
            ->get(route('order.export-pdf', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        actingAs($actor)
            ->get(route('order.export-full-pdf', ['date_from' => '2099-01-01']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });

    it('returns 403 for soda order export without view-order', function () {
        actingAs(ordActor())
            ->get(route('order.export'))
            ->assertForbidden();

        actingAs(ordActor())
            ->get(route('order.export-full'))
            ->assertForbidden();
    });

    it('AJAX filters orders by dealer_id', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer1 = mkOrdDealer($broker->id, $brand->id);
        $dealer2 = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order']);
        mkOrder($broker->id, $brand->id, $dealer1->id);
        mkOrder($broker->id, $brand->id, $dealer2->id);

        $response = actingAs($actor)
            ->getJson(route('order.index')."?dealer_id={$dealer1->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX filters orders by date_from', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order']);
        mkOrder($broker->id, $brand->id, $dealer->id, ['order_date' => '2026-01-01']);
        mkOrder($broker->id, $brand->id, $dealer->id, ['order_date' => '2026-03-01']);

        $response = actingAs($actor)
            ->getJson(route('order.index').'?date_from=2026-02-01', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('returns bag totals for the filtered order list', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['view-order']);
        $transporter = User::factory()->create(['status' => 1]);

        $unpaid = mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date' => '2026-01-15',
            'payment_status' => 'unpaid',
        ]);
        $openLine = mkOrderItem($unpaid->id, $product->id, ['qty' => 10]);
        $untouchedLine = mkOrderItem($unpaid->id, $product->id, ['qty' => 5]);
        DispatchManagement::create([
            'order_id' => $unpaid->id,
            'order_item_id' => $openLine->id,
            'product_id' => $product->id,
            'no_of_bags' => 4,
            'dispatch_date' => '2026-01-16',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $removedLine = mkOrderItem($unpaid->id, $product->id, ['qty' => 100]);
        $removedLine->delete();
        $voidDispatch = DispatchManagement::create([
            'order_id' => $unpaid->id,
            'order_item_id' => $untouchedLine->id,
            'product_id' => $product->id,
            'no_of_bags' => 20,
            'dispatch_date' => '2026-01-16',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $voidDispatch->delete();

        $paid = mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date' => '2026-02-01',
            'payment_status' => 'paid',
        ]);
        $paidLine = mkOrderItem($paid->id, $product->id, ['qty' => 8]);
        DispatchManagement::create([
            'order_id' => $paid->id,
            'order_item_id' => $paidLine->id,
            'product_id' => $product->id,
            'no_of_bags' => 8,
            'dispatch_date' => '2026-02-02',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 1,
            'accrued_late_fee' => 0,
        ]);

        $base = route('order.index').'?date_from=2026-01-01&date_to=2026-03-01';

        $all = actingAs($actor)
            ->getJson($base, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($all->json('bag_summary'))->toBe([
            'ordered' => 23,
            'dispatched' => 12,
            'pending' => 11,
        ]);

        $unpaidOnly = actingAs($actor)
            ->getJson($base.'&payment_status=unpaid', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($unpaidOnly->json('bag_summary'))->toBe([
            'ordered' => 15,
            'dispatched' => 4,
            'pending' => 11,
        ]);

        expect($all->json('kg_summary'))->toBe([
            'ordered' => 0,
            'dispatched' => 0,
            'pending' => 0,
        ]);
    });

    it('returns contract kg totals for the filtered order list and leaves qty lines on the bag cards', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['view-order']);
        $transporter = User::factory()->create(['status' => 1]);

        $kgOrder = mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date' => '2026-01-15',
            'payment_status' => 'unpaid',
        ]);
        $kgLine = mkOrderItem($kgOrder->id, $product->id, [
            'qty' => 0,
            'contract_qty_kg' => 1000,
        ]);
        DispatchManagement::create([
            'order_id' => $kgOrder->id,
            'order_item_id' => $kgLine->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'bag_kg' => 40,
            'dispatch_kg' => 200,
            'line_role' => 'main',
            'dispatch_date' => '2026-01-16',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);

        $qtyOrder = mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date' => '2026-01-20',
            'payment_status' => 'paid',
        ]);
        mkOrderItem($qtyOrder->id, $product->id, ['qty' => 12]);

        $base = route('order.index').'?date_from=2026-01-01&date_to=2026-03-01';

        $all = actingAs($actor)
            ->getJson($base, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($all->json('bag_summary'))->toBe([
            'ordered' => 12,
            'dispatched' => 0,
            'pending' => 12,
        ])->and($all->json('kg_summary'))->toBe([
            'ordered' => 1000,
            'dispatched' => 200,
            'pending' => 800,
        ]);

        $paidOnly = actingAs($actor)
            ->getJson($base.'&payment_status=paid', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($paidOnly->json('bag_summary'))->toBe([
            'ordered' => 12,
            'dispatched' => 0,
            'pending' => 12,
        ])->and($paidOnly->json('kg_summary'))->toBe([
            'ordered' => 0,
            'dispatched' => 0,
            'pending' => 0,
        ]);
    });

    it('counts only the selected product lines on listing cards, rows, details, and export', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $nafed = mkOrdProduct($brand->id, ['name' => 'COTTON CAKE NAFED 50 KG JADO']);
        $plastic = mkOrdProduct($brand->id, ['name' => 'COTTON CAKE PLASTIC 40 KG JADO']);
        $bags = mkOrdProduct($brand->id, ['name' => 'Bag Feed']);
        $actor = ordActor(['view-order']);
        $transporter = User::factory()->create(['status' => 1]);

        $order = mkOrder($broker->id, $brand->id, $dealer->id, [
            'unique_order_id' => 'ORD/PRODUCT-FILTER',
            'order_date' => '2026-01-15',
            'payment_status' => 'unpaid',
        ]);
        $nafedLine = mkOrderItem($order->id, $nafed->id, [
            'qty' => 0,
            'contract_qty_kg' => 44000,
            'unit_price' => 1800,
            'total_price' => 79200000,
        ]);
        mkOrderItem($order->id, $plastic->id, [
            'qty' => 0,
            'contract_qty_kg' => 40000,
            'unit_price' => 2000,
            'total_price' => 80000000,
        ]);
        mkOrderItem($order->id, $bags->id, [
            'qty' => 20,
            'unit_price' => 100,
            'total_price' => 2000,
        ]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $nafedLine->id,
            'product_id' => $nafed->id,
            'no_of_bags' => 100,
            'bag_kg' => 50,
            'dispatch_kg' => 5000,
            'line_role' => 'main',
            'dispatch_date' => '2026-01-16',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);

        $base = route('order.index').'?date_from=2026-01-01&date_to=2026-03-01';

        $all = actingAs($actor)
            ->getJson($base, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($all->json('kg_summary'))->toBe([
            'ordered' => 84000,
            'dispatched' => 5000,
            'pending' => 79000,
        ])->and($all->json('bag_summary'))->toBe([
            'ordered' => 20,
            'dispatched' => 0,
            'pending' => 20,
        ])->and($all->json('data.0.first_ordered'))->toContain('Mixed');

        $filtered = actingAs($actor)
            ->getJson($base.'&product_id='.$nafed->id, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($filtered->json('recordsTotal'))->toBe(1)
            ->and($filtered->json('kg_summary'))->toBe([
                'ordered' => 44000,
                'dispatched' => 5000,
                'pending' => 39000,
            ])->and($filtered->json('bag_summary'))->toBe([
                'ordered' => 0,
                'dispatched' => 0,
                'pending' => 0,
            ])->and($filtered->json('data.0.first_ordered'))->toContain('44000 KG')
            ->and($filtered->json('data.0.first_dispatched'))->toContain('5000 KG')
            ->and($filtered->json('data.0.first_pending'))->toContain('39000 KG')
            ->and($filtered->json('data.0.first_ordered'))->toContain('COTTON CAKE NAFED 50 KG JADO');

        $detail = actingAs($actor)
            ->getJson(route('order.listItemsDetail', $order).'?product_id='.$nafed->id)
            ->assertOk();

        expect($detail->json('html'))->toContain('COTTON CAKE NAFED 50 KG JADO')
            ->and($detail->json('html'))->not->toContain('COTTON CAKE PLASTIC 40 KG JADO')
            ->and($detail->json('html'))->not->toContain('Bag Feed');

        $export = actingAs($actor)->get(route('order.export', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-03-01',
            'product_id' => $nafed->id,
        ]));
        $export->assertOk();
        $exportText = sodaSheetText(sodaWorkbook($export)->getSheet(0));
        $bagRow = collect(sodaWorkbook($export)->getSheet(0)->toArray())
            ->first(fn ($row) => ($row[0] ?? '') === 'Total number of bags');

        expect($exportText)->toContain('COTTON CAKE NAFED 50 KG JADO')
            ->and(str_contains($exportText, 'COTTON CAKE PLASTIC 40 KG JADO'))->toBeFalse()
            ->and(str_contains($exportText, 'Bag Feed'))->toBeFalse()
            ->and((int) $bagRow[1])->toBe(0);
    });

    it('defaults listing to current financial year by order_date plus older pending orders', function () {
        Carbon::setTestNow('2026-07-08 12:00:00');

        $brand  = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor  = ordActor(['view-order']);

        mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date'       => '2026-05-01',
            'payment_status'   => 'paid',
        ]);

        mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date'       => '2025-06-01',
            'payment_status'   => 'paid',
        ]);

        mkOrder($broker->id, $brand->id, $dealer->id, [
            'order_date'       => '2025-06-01',
            'payment_status'   => 'unpaid',
        ]);

        $response = actingAs($actor)
            ->getJson(route('order.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(2);

        Carbon::setTestNow();
    });

    it('AJAX filters orders by date_to', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order']);
        mkOrder($broker->id, $brand->id, $dealer->id, ['order_date' => '2026-01-01']);
        mkOrder($broker->id, $brand->id, $dealer->id, ['order_date' => '2026-03-01']);

        $response = actingAs($actor)
            ->getJson(route('order.index').'?date_to=2026-02-01', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX action column shows delete button when user has delete-order', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order', 'delete-order']);
        mkOrder($broker->id, $brand->id, $dealer->id);

        $response = actingAs($actor)
            ->getJson(route('order.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('data.0.action'))->toContain('deleteOrder');
    });

    it('AJAX action column hides delete button when user lacks delete-order', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['view-order', 'edit-order']);
        mkOrder($broker->id, $brand->id, $dealer->id);

        $response = actingAs($actor)
            ->getJson(route('order.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('data.0.action'))->not->toContain('deleteOrder');
    });

    it('broker role only sees their own orders in AJAX', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer1 = mkOrdDealer($broker1->id, $brand->id);
        $dealer2 = mkOrdDealer($broker2->id, $brand->id);
        mkOrder($broker1->id, $brand->id, $dealer1->id);
        mkOrder($broker2->id, $brand->id, $dealer2->id);
        ordGrant($broker1, ['view-order']);

        $response = actingAs($broker1)
            ->getJson(route('order.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });
});

// ─────────────────────────────────────────────

describe('create', function () {
    it('returns create view with brands, brokers, and products', function () {
        $actor = ordActor(['add-order']);
        actingAs($actor)
            ->get(route('order.create'))
            ->assertOk()
            ->assertViewIs('order_management.create')
            ->assertViewHas('brands')
            ->assertViewHas('brokers')
            ->assertViewHas('products')
            ->assertViewHas('order_id')
            ->assertSee('Product Item')
            ->assertSee('id="productItemQty"', false)
            ->assertSee('id="productItemKg"', false)
            ->assertSee('order-mode-qty', false);
    });

    it('auto-generated order_id has correct financial-year prefix', function () {
        $actor = ordActor(['add-order']);
        $response = actingAs($actor)->get(route('order.create'));
        $orderId = $response->viewData('order_id');

        expect($orderId)->toStartWith('ORD/');
    });

    it('passes locked_dealer for dealer-role user', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealerUser = mkOrdDealerUser();
        mkOrdDealer($broker->id, $brand->id, $dealerUser->id);
        ordGrant($dealerUser, ['add-order']);

        $response = actingAs($dealerUser)->get(route('order.create'));
        expect($response->viewData('locked_dealer'))->not->toBeNull();
    });
});

// ─────────────────────────────────────────────

describe('store-validation', function () {
    it('fails when unique_order_id is missing', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['unique_order_id' => '']))
            ->assertSessionHasErrors(['unique_order_id']);
    });

    it('fails when unique_order_id is already taken', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);
        mkOrder($broker->id, $brand->id, $dealer->id, ['unique_order_id' => 'ORD/DUPLICATE']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['unique_order_id' => 'ORD/DUPLICATE']))
            ->assertSessionHasErrors(['unique_order_id']);
    });

    it('fails when broker_id is not an active broker', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker(['status' => 0]); // inactive
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id))
            ->assertSessionHasErrors(['broker_id']);
    });

    it('fails when brand_id is inactive', function () {
        $brand = mkOrdBrand(['status' => 0]); // inactive
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id))
            ->assertSessionHasErrors(['brand_id']);
    });

    it('fails when dealer_id does not exist', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, 99999, $product->id))
            ->assertSessionHasErrors(['dealer_id']);
    });

    it('fails when order_date is missing', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['order_date' => '']))
            ->assertSessionHasErrors(['order_date']);
    });

    it('fails when delivery_address is missing', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['delivery_address' => '']))
            ->assertSessionHasErrors(['delivery_address']);
    });

    it('fails when payment_status is invalid', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['payment_status' => 'invalid']))
            ->assertSessionHasErrors(['payment_status']);
    });

    it('fails when payment_type is invalid', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['payment_type' => 'cheque']))
            ->assertSessionHasErrors(['payment_type']);
    });

    it('stores payment_type on create', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'payment_type' => 'credit',
        ]))->assertRedirect(route('order.index'));

        expect(OrderManagement::latest('id')->first()->payment_type)->toBe('credit');
    });

    it('fails when payment_status=partial and partial_paid_amount is missing', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
                'payment_status' => 'partial',
                'partial_paid_amount' => '',
            ]))
            ->assertSessionHasErrors(['partial_paid_amount']);
    });

    it('fails when product_id array is empty', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, 0, [
                'product_id' => [],
                'qty' => [],
                'price' => [],
            ]))
            ->assertSessionHasErrors(['product_id']);
    });

    it('fails when product_id does not exist', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, 99999))
            ->assertSessionHasErrors(['product_id.0']);
    });

    it('fails when qty is less than 1', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['qty' => [0]]))
            ->assertSessionHasErrors(['qty.0']);
    });

    it('fails when price is negative', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, ['price' => [-10]]))
            ->assertSessionHasErrors(['price.0']);
    });
});

// ─────────────────────────────────────────────

describe('store-persistence', function () {
    it('creates an order record in the database', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => 'ORD/2025-26/0001',
            'delivery_address' => 'Warehouse 1',
        ]));

        assertDatabaseHas('order_management', [
            'unique_order_id' => 'ORD/2025-26/0001',
            'broker_id' => $broker->id,
            'brand_id' => $brand->id,
            'dealer_id' => $dealer->id,
            'delivery_address' => 'Warehouse 1',
        ]);
    });

    it('creates order items for each product line', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product1 = mkOrdProduct($brand->id);
        $product2 = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product1->id, [
            'product_id' => [$product1->id, $product2->id],
            'qty' => [5, 8],
            'price' => ['100.00', '200.00'],
        ]));

        $order = OrderManagement::latest()->first();
        expect($order->items)->toHaveCount(2);
    });

    it('calculates grand_total correctly from line items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        // qty=5, price=200 → total=1000
        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'qty' => [5],
            'price' => ['200.00'],
        ]));

        $order = OrderManagement::latest()->first();
        expect((float) $order->grand_total)->toBe(1000.0);
    });

    it('stores partial_paid_amount when payment_status=partial', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'payment_status' => 'partial',
            'partial_paid_amount' => '500.00',
        ]));

        $order = OrderManagement::latest()->first();
        expect((float) $order->partial_paid_amount)->toBe(500.0);
    });

    it('sets partial_paid_amount to null when payment_status is not partial', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'payment_status' => 'unpaid',
            'partial_paid_amount' => '500.00',
        ]));

        $order = OrderManagement::latest()->first();
        expect($order->partial_paid_amount)->toBeNull();
    });

    it('redirects to order.index after successful store', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id))
            ->assertRedirect(route('order.index'));
    });
});

// ─────────────────────────────────────────────

describe('show', function () {
    it('returns show view with order details', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);
        $actor = ordActor(['view-order']);

        actingAs($actor)
            ->get(route('order.show', $order))
            ->assertOk()
            ->assertViewIs('order_management.show')
            ->assertViewHas('order', fn ($o) => $o->id === $order->id);
    });

    it('returns 403 when broker tries to view another broker\'s order', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer = mkOrdDealer($broker1->id, $brand->id);
        $order = mkOrder($broker1->id, $brand->id, $dealer->id);
        ordGrant($broker2, ['view-order']);

        actingAs($broker2)
            ->get(route('order.show', $order))
            ->assertForbidden();
    });

    it('eager loads broker, brand, dealer, and items on show', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);

        $response = actingAs(ordActor(['view-order']))
            ->get(route('order.show', $order));

        $loaded = $response->viewData('order');
        expect($loaded->relationLoaded('broker'))->toBeTrue()
            ->and($loaded->relationLoaded('brand'))->toBeTrue()
            ->and($loaded->relationLoaded('dealer'))->toBeTrue()
            ->and($loaded->relationLoaded('items'))->toBeTrue();
    });
});

// ─────────────────────────────────────────────

describe('edit', function () {
    it('returns edit view with order data', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);
        $actor = ordActor(['edit-order']);

        actingAs($actor)
            ->get(route('order.edit', $order))
            ->assertOk()
            ->assertViewIs('order_management.edit')
            ->assertViewHas('order')
            ->assertViewHas('brands')
            ->assertViewHas('dealers')
            ->assertSee('Product Item')
            ->assertSee('order-mode-qty', false);
    });

    it('returns 403 when broker tries to edit another broker\'s order', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer = mkOrdDealer($broker1->id, $brand->id);
        $order = mkOrder($broker1->id, $brand->id, $dealer->id);
        ordGrant($broker2, ['edit-order']);

        actingAs($broker2)
            ->get(route('order.edit', $order))
            ->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('update-validation', function () {
    it('allows same unique_order_id on self-update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id, ['unique_order_id' => 'ORD/MINE']);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => 'ORD/MINE',
            'item_id' => [$item->id],
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertRedirect(route('order.index'));
    });

    it('fails when trying to change broker on order that has dispatched items', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer = mkOrdDealer($broker1->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker1->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker2->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertSessionHasErrors(['broker_id']);
    });

    it('fails when trying to change payment_type on order that has dispatched items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id, ['payment_type' => 'cash']);
        $item = mkOrderItem($order->id, $product->id);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
            'payment_type' => 'credit',
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertSessionHasErrors(['payment_type']);

        expect($order->fresh()->payment_type)->toBe('cash');
    });

    it('fails when trying to reduce qty below dispatched qty', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 10]);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 8, // dispatched 8 of 10
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
            'qty' => [3], // 3 < 8 dispatched
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertSessionHasErrors(['qty']);
    });

    it('fails when trying to remove a dispatched item', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product1 = mkOrdProduct($brand->id);
        $product2 = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item1 = mkOrderItem($order->id, $product1->id);
        $item2 = mkOrderItem($order->id, $product2->id);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item2->id,
            'product_id' => $product2->id,
            'no_of_bags' => 3,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['edit-order']);

        // Submitting only item1 (item2 is omitted → would be deleted)
        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product1->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item1->id], // item2 not in list → wants to delete
            'product_id' => [$product1->id],
            'qty' => [10],
            'price' => ['100.00'],
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertSessionHasErrors(['product_id']);
    });
});

// ─────────────────────────────────────────────

describe('update-persistence', function () {
    it('updates order fields', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'delivery_address' => 'Updated Warehouse',
            'payment_status' => 'paid',
            'item_id' => [$item->id],
        ]);

        actingAs($actor)->put(route('order.update', $order), $payload);

        assertDatabaseHas('order_management', [
            'id' => $order->id,
            'delivery_address' => 'Updated Warehouse',
            'payment_status' => 'paid',
        ]);
    });

    it('updates existing order item quantities and price', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 10, 'unit_price' => 100]);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
            'qty' => [20],
            'price' => ['150.00'],
        ]);

        actingAs($actor)->put(route('order.update', $order), $payload);

        assertDatabaseHas('order_items', [
            'id' => $item->id,
            'qty' => 20,
            'unit_price' => 150.00,
        ]);
    });

    it('recalculates grand_total on update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 10, 'unit_price' => 100]);
        $actor = ordActor(['edit-order']);

        // Update: qty=5, price=300 → total=1500
        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
            'qty' => [5],
            'price' => ['300.00'],
        ]);

        actingAs($actor)->put(route('order.update', $order), $payload);

        $order->refresh();
        expect((float) $order->grand_total)->toBe(1500.0);
    });

    it('removes un-submitted item from order (soft-delete)', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product1 = mkOrdProduct($brand->id);
        $product2 = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item1 = mkOrderItem($order->id, $product1->id);
        $item2 = mkOrderItem($order->id, $product2->id); // will be removed
        $actor = ordActor(['edit-order']);

        // Only submit item1 (item2 is not in item_id array)
        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product1->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item1->id],
            'product_id' => [$product1->id],
            'qty' => [10],
            'price' => ['100.00'],
        ]);

        actingAs($actor)->put(route('order.update', $order), $payload);

        assertSoftDeleted('order_items', ['id' => $item2->id]);
    });

    it('removes pending weekly report rows when order line is removed on update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product1 = mkOrdProduct($brand->id);
        $product2 = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item1 = mkOrderItem($order->id, $product1->id);
        $item2 = mkOrderItem($order->id, $product2->id);
        $actor = ordActor(['edit-order']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $weeklyItem = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item2->id,
            'product_id' => $product2->id,
            'quantity' => 5,
            'status' => WeeklyReportItem::STATUS_PENDING,
        ]);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product1->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item1->id],
            'product_id' => [$product1->id],
            'qty' => [10],
            'price' => ['100.00'],
        ]);

        actingAs($actor)->put(route('order.update', $order), $payload);

        assertSoftDeleted('weekly_report_items', ['id' => $weeklyItem->id]);
        assertSoftDeleted('order_items', ['id' => $item2->id]);
    });

    it('blocks removing order line with confirmed weekly report row', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product1 = mkOrdProduct($brand->id);
        $product2 = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item1 = mkOrderItem($order->id, $product1->id);
        $item2 = mkOrderItem($order->id, $product2->id);
        $actor = ordActor(['edit-order']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item2->id,
            'product_id' => $product2->id,
            'quantity' => 5,
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product1->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item1->id],
            'product_id' => [$product1->id],
            'qty' => [10],
            'price' => ['100.00'],
        ]);

        actingAs($actor)
            ->from(route('order.edit', $order))
            ->put(route('order.update', $order), $payload)
            ->assertRedirect(route('order.edit', $order))
            ->assertSessionHasErrors('product_id');

        assertDatabaseHas('order_items', ['id' => $item2->id]);
    });

    it('redirects to order.index after successful update', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['edit-order']);

        $payload = ordPayload($broker->id, $brand->id, $dealer->id, $product->id, [
            'unique_order_id' => $order->unique_order_id,
            'item_id' => [$item->id],
        ]);

        actingAs($actor)
            ->put(route('order.update', $order), $payload)
            ->assertRedirect(route('order.index'));
    });
});

// ─────────────────────────────────────────────

describe('deleteCheck', function () {
    it('returns can_delete=true when no dispatches exist', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.deleteCheck', $order))
            ->assertOk();

        expect($response->json('can_delete'))->toBeTrue()
            ->and($response->json('dispatched_items'))->toBeEmpty();
    });

    it('returns can_delete=false with dispatched_items when dispatches exist', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 10]);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.deleteCheck', $order))
            ->assertOk();

        expect($response->json('can_delete'))->toBeFalse()
            ->and($response->json('dispatched_items'))->toHaveCount(1);
    });

    it('returns can_delete=false when a live daily dispatch row exists', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['view-order']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'status' => WeeklyReportItem::STATUS_PENDING,
        ]);

        $response = actingAs($actor)
            ->getJson(route('order.deleteCheck', $order))
            ->assertOk();

        expect($response->json('can_delete'))->toBeFalse()
            ->and($response->json('has_daily_dispatch'))->toBeTrue()
            ->and($response->json('dispatched_items'))->toBeEmpty();
    });

    it('returns can_delete=true when dispatch and daily dispatch rows are soft-deleted', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['view-order']);
        $transporter = User::factory()->create(['status' => 1]);
        $dispatch = DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $dispatch->delete();
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $weeklyItem = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);
        $weeklyItem->delete();

        $response = actingAs($actor)
            ->getJson(route('order.deleteCheck', $order))
            ->assertOk();

        expect($response->json('can_delete'))->toBeTrue()
            ->and($response->json('has_daily_dispatch'))->toBeFalse();
    });

    it('returns 403 when broker tries to check another broker\'s order', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer = mkOrdDealer($broker1->id, $brand->id);
        $order = mkOrder($broker1->id, $brand->id, $dealer->id);

        actingAs($broker2)
            ->getJson(route('order.deleteCheck', $order))
            ->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('destroy', function () {
    it('soft-deletes the order', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);
        $actor = ordActor(['delete-order']);

        actingAs($actor)->delete(route('order.destroy', $order));

        assertSoftDeleted('order_management', ['id' => $order->id]);
    });

    it('soft-deletes the order items when order is destroyed', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['delete-order']);

        actingAs($actor)->delete(route('order.destroy', $order));

        assertSoftDeleted('order_items', ['id' => $item->id]);
    });

    it('blocks deletion when order has dispatched items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 3,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['delete-order']);

        actingAs($actor)
            ->delete(route('order.destroy', $order))
            ->assertRedirect(route('order.index'));

        // Order should NOT be deleted
        expect(OrderManagement::find($order->id))->not->toBeNull();
    });

    it('redirects to order.index with success message after destroy', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['delete-order']);

        actingAs($actor)
            ->delete(route('order.destroy', $order))
            ->assertRedirect(route('order.index'));
    });

    it('blocks deletion when order has a live daily dispatch row', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['delete-order']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $weeklyItem = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => WeeklyReportItem::STATUS_PENDING,
        ]);

        actingAs($actor)
            ->delete(route('order.destroy', $order))
            ->assertRedirect(route('order.index'));

        expect(OrderManagement::find($order->id))->not->toBeNull();
        expect(WeeklyReportItem::find($weeklyItem->id))->not->toBeNull();
    });

    it('allows deletion when dispatch and daily dispatch rows are soft-deleted', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['delete-order']);
        $transporter = User::factory()->create(['status' => 1]);
        $dispatch = DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 3,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $dispatch->delete();
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $weeklyItem = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);
        $weeklyItem->delete();

        actingAs($actor)->delete(route('order.destroy', $order));

        assertSoftDeleted('order_management', ['id' => $order->id]);
    });

    it('blocks deletion when order has confirmed weekly report rows', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id);
        $actor = ordActor(['delete-order']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);

        actingAs($actor)
            ->delete(route('order.destroy', $order))
            ->assertRedirect(route('order.index'));

        expect(OrderManagement::find($order->id))->not->toBeNull();
    });
});

// ─────────────────────────────────────────────

describe('bulkDelete', function () {
    it('returns 400 when ids array is empty', function () {
        $actor = ordActor(['delete-order']);
        actingAs($actor)
            ->postJson(route('order.bulkDelete'), ['ids' => null])
            ->assertStatus(400)
            ->assertJson(['message' => 'No records selected.']);
    });

    it('soft-deletes selected orders', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order1 = mkOrder($broker->id, $brand->id, $dealer->id);
        $order2 = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['delete-order']);

        actingAs($actor)
            ->postJson(route('order.bulkDelete'), ['ids' => [$order1->id, $order2->id]])
            ->assertOk();

        assertSoftDeleted('order_management', ['id' => $order1->id]);
        assertSoftDeleted('order_management', ['id' => $order2->id]);
    });

    it('returns 422 and blocks if any order has dispatched items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order1 = mkOrder($broker->id, $brand->id, $dealer->id, ['unique_order_id' => 'ORD/BLOCKED']);
        $item = mkOrderItem($order1->id, $product->id);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order1->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['delete-order']);

        $response = actingAs($actor)
            ->postJson(route('order.bulkDelete'), ['ids' => [$order1->id]])
            ->assertStatus(422);

        expect($response->json('blocked'))->toBeTrue();
    });

    it('returns success message on successful bulk delete', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['delete-order']);

        actingAs($actor)
            ->postJson(route('order.bulkDelete'), ['ids' => [$order->id]])
            ->assertOk()
            ->assertJson(['message' => 'Selected orders deleted successfully.']);
    });
});

// ─────────────────────────────────────────────

describe('checkDispatchEligibility', function () {
    it('returns eligible=true when no prior orders exist', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.dispatchCheck', $order))
            ->assertOk();

        expect($response->json('eligible'))->toBeTrue();
    });

    it('returns eligible=true when all prior orders are fully dispatched', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order1 = mkOrder($broker->id, $brand->id, $dealer->id);
        $order2 = mkOrder($broker->id, $brand->id, $dealer->id);
        $item1 = mkOrderItem($order1->id, $product->id, ['qty' => 5]);
        $transporter = User::factory()->create(['status' => 1]);
        // Fully dispatch order1
        DispatchManagement::create([
            'order_id' => $order1->id,
            'order_item_id' => $item1->id,
            'product_id' => $product->id,
            'no_of_bags' => 5, // fully dispatched
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.dispatchCheck', $order2))
            ->assertOk();

        expect($response->json('eligible'))->toBeTrue();
    });

    it('returns eligible=true when a prior order is not fully dispatched', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order1 = mkOrder($broker->id, $brand->id, $dealer->id, ['unique_order_id' => 'ORD/BLOCKER']);
        $order2 = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order1->id, $product->id, ['qty' => 10]); // no dispatches → not fully dispatched
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.dispatchCheck', $order2))
            ->assertOk();

        // Sequential dispatch is commented out. Expect eligible=false again if that lookup is restored.
        expect($response->json('eligible'))->toBeTrue();
    });
});

// ─────────────────────────────────────────────

describe('listItemsDetail', function () {
    it('returns JSON with html for order items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.listItemsDetail', $order))
            ->assertOk();

        expect($response->json('html'))->not->toBeNull();
    });

    it('returns 404 when broker accesses another broker\'s order items (scoped out)', function () {
        $brand = mkOrdBrand();
        $broker1 = mkOrdBroker();
        $broker2 = mkOrdBroker();
        $dealer = mkOrdDealer($broker1->id, $brand->id);
        $order = mkOrder($broker1->id, $brand->id, $dealer->id);
        ordGrant($broker2, ['view-order']);

        // listItemsDetail uses scopeOrders + firstOrFail → 404 when order not in scope
        actingAs($broker2)
            ->getJson(route('order.listItemsDetail', $order))
            ->assertNotFound();
    });
});

// ─────────────────────────────────────────────

describe('lastItemPrice', function () {
    it('returns null when dealer_id or product_id is missing', function () {
        $actor = ordActor(['view-order']);

        actingAs($actor)
            ->getJson(route('order.lastItemPrice'))
            ->assertOk()
            ->assertJson(['price' => null]);
    });

    it('returns null when no prior order items exist for that dealer/product', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.lastItemPrice')."?dealer_id={$dealer->id}&product_id={$product->id}")
            ->assertOk();

        expect($response->json('price'))->toBeNull();
    });

    it('returns unit_price from the most recent order item for dealer/product', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id, ['unit_price' => 250.00, 'total_price' => 2500.00]);
        $actor = ordActor(['view-order']);

        $response = actingAs($actor)
            ->getJson(route('order.lastItemPrice')."?dealer_id={$dealer->id}&product_id={$product->id}")
            ->assertOk();

        expect($response->json('price'))->toBe('250.00');
    });
});

// ─────────────────────────────────────────────

describe('model-methods', function () {
    it('isFullyDispatched returns true when all items dispatched', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 5]);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);

        $order = OrderManagement::with('items.dispatches')->find($order->id);
        expect($order->isFullyDispatched())->toBeTrue();
    });

    it('isFullyDispatched returns false when items not fully dispatched', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id, ['qty' => 10]);

        $order = OrderManagement::with('items.dispatches')->find($order->id);
        expect($order->isFullyDispatched())->toBeFalse();
    });

    it('isFullyDispatched returns true for an order with no items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);

        $order = OrderManagement::with('items.dispatches')->find($order->id);
        expect($order->isFullyDispatched())->toBeTrue();
    });

    it('totalOrderedQty sums all item quantities', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        mkOrderItem($order->id, $product->id, ['qty' => 5]);
        mkOrderItem($order->id, $product->id, ['qty' => 8]);

        $order = OrderManagement::with('items')->find($order->id);
        expect($order->totalOrderedQty())->toBe(13);
    });

    it('dispatchPercent returns 0 when no items', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);

        $order = OrderManagement::with('items.dispatches')->find($order->id);
        expect($order->dispatchPercent())->toBe(0);
    });

    it('dispatchPercent returns correct percentage when partially dispatched', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $order = mkOrder($broker->id, $brand->id, $dealer->id);
        $item = mkOrderItem($order->id, $product->id, ['qty' => 10]);
        $transporter = User::factory()->create(['status' => 1]);
        DispatchManagement::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'no_of_bags' => 5,
            'dispatch_date' => '2026-01-15',
            'transport_id' => $transporter->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => 0,
            'accrued_late_fee' => 0,
        ]);

        $order = OrderManagement::with('items.dispatches')->find($order->id);
        expect($order->dispatchPercent())->toBe(50);
    });

    it('paymentBadge returns correct badge for each status', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);

        $unpaid = mkOrder($broker->id, $brand->id, $dealer->id, ['payment_status' => 'unpaid']);
        $paid = mkOrder($broker->id, $brand->id, $dealer->id, ['payment_status' => 'paid']);
        $partial = mkOrder($broker->id, $brand->id, $dealer->id, ['payment_status' => 'partial']);

        expect($unpaid->paymentBadge())->toContain('Unpaid')
            ->and($paid->paymentBadge())->toContain('Paid')
            ->and($partial->paymentBadge())->toContain('Partial');
    });

    it('weightedAvgUnitPrice divides grand_total by total ordered qty', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        // grand_total=1000, qty=10 → avg=100
        $order = mkOrder($broker->id, $brand->id, $dealer->id, ['grand_total' => 1000]);
        mkOrderItem($order->id, $product->id, ['qty' => 10]);

        $order = OrderManagement::with('items')->find($order->id);
        expect($order->weightedAvgUnitPrice())->toBe(100.0);
    });
});

function orderImportFile(array $rows): \Illuminate\Http\UploadedFile
{
    $headings = \App\Exports\OrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray(array_merge([$headings], $rows), null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'ordimp') . '.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);

    return new \Illuminate\Http\UploadedFile(
        $path,
        'soda-orders.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

describe('order import', function () {
    it('downloads the sample workbook', function () {
        $actor = ordActor(['add-order']);

        $response = actingAs($actor)
            ->get(route('order.import-sample'))
            ->assertOk()
            ->assertDownload('soda-order-import-sample.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'ordsample');
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheetByName('Orders');

        expect($sheet->getComment('C1')->getText()->getPlainText())->toContain('broker name')
            ->and($sheet->getComment('E1')->getText()->getPlainText())->toContain('dealer code');
    });

    it('imports two product lines as one order', function () {
        $brand = mkOrdBrand(['name' => 'Import Brand']);
        $broker = mkOrdBroker(['name' => 'Import Broker']);
        $dealer = mkOrdDealer($broker->id, $brand->id, null, ['code_no' => 'IMP-D1']);
        $feed = mkOrdProduct($brand->id, ['name' => 'Import Feed']);
        $mash = mkOrdProduct($brand->id, ['name' => 'Import Mash']);
        $actor = ordActor(['add-order']);

        $file = orderImportFile([
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'credit', '', 'Import Feed', 40, 800],
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'credit', '', 'Import Mash', 10, 500],
        ]);

        actingAs($actor)
            ->post(route('order.import'), ['file' => $file])
            ->assertRedirect(route('order.index'));

        $order = OrderManagement::first();
        expect($order)->not->toBeNull()
            ->and($order->unique_order_id)->toStartWith('ORD/2026-27/')
            ->and((int) $order->dealer_id)->toBe((int) $dealer->id)
            ->and($order->items)->toHaveCount(2)
            ->and((int) $order->items->firstWhere('product_id', $feed->id)->qty)->toBe(40)
            ->and((float) $order->grand_total)->toBe(37000.0);
    });

    it('imports nothing when a product name does not match', function () {
        $brand = mkOrdBrand(['name' => 'Import Brand']);
        $broker = mkOrdBroker(['name' => 'Import Broker']);
        mkOrdDealer($broker->id, $brand->id, null, ['code_no' => 'IMP-D1']);
        mkOrdProduct($brand->id, ['name' => 'Import Feed']);
        $actor = ordActor(['add-order']);

        $file = orderImportFile([
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'cash', '', 'Missing Feed', 5, 100],
        ]);

        actingAs($actor)
            ->from(route('order.index'))
            ->post(route('order.import'), ['file' => $file])
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('error');

        expect(OrderManagement::count())->toBe(0);
    });

    it('uses the dealer shop address when delivery address is blank', function () {
        $brand = mkOrdBrand(['name' => 'Import Brand']);
        $broker = mkOrdBroker(['name' => 'Import Broker']);
        mkOrdDealer($broker->id, $brand->id, null, [
            'code_no' => 'IMP-D1',
            'firm_shop_address' => 'Dealer shop, city',
        ]);
        mkOrdProduct($brand->id, ['name' => 'Import Feed']);
        $actor = ordActor(['add-order']);

        $file = orderImportFile([
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', '', 'unpaid', 'credit', '', 'Import Feed', 10, 100],
        ]);

        actingAs($actor)
            ->post(route('order.import'), ['file' => $file])
            ->assertRedirect(route('order.index'));

        expect(OrderManagement::first()->delivery_address)->toBe('Dealer shop, city');
    });

    it('allows the same product on two order groups', function () {
        $brand = mkOrdBrand(['name' => 'Import Brand']);
        $broker = mkOrdBroker(['name' => 'Import Broker']);
        mkOrdDealer($broker->id, $brand->id, null, ['code_no' => 'IMP-D1']);
        $feed = mkOrdProduct($brand->id, ['name' => 'Import Feed']);
        $actor = ordActor(['add-order']);

        $file = orderImportFile([
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'credit', '', 'Import Feed', 40, 800],
            ['2', '2026-11-03', 'Import Broker', 'Import Brand', 'IMP-D1', 'Other road', 'paid', 'cash', '', 'Import Feed', 5, 700],
        ]);

        actingAs($actor)
            ->post(route('order.import'), ['file' => $file])
            ->assertRedirect(route('order.index'));

        expect(OrderManagement::count())->toBe(2);
        $lines = \App\Models\OrderItem::where('product_id', $feed->id)->get();
        expect($lines)->toHaveCount(2)
            ->and($lines->pluck('order_id')->unique())->toHaveCount(2);
    });

    it('allows the same product twice inside one order group', function () {
        $brand = mkOrdBrand(['name' => 'Import Brand']);
        $broker = mkOrdBroker(['name' => 'Import Broker']);
        mkOrdDealer($broker->id, $brand->id, null, ['code_no' => 'IMP-D1']);
        $feed = mkOrdProduct($brand->id, ['name' => 'Import Feed']);
        $actor = ordActor(['add-order']);

        $file = orderImportFile([
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'credit', '', 'Import Feed', 40, 800],
            ['1', '2026-11-02', 'Import Broker', 'Import Brand', 'IMP-D1', 'Shop road', 'unpaid', 'credit', '', 'Import Feed', 10, 750],
        ]);

        actingAs($actor)
            ->post(route('order.import'), ['file' => $file])
            ->assertRedirect(route('order.index'));

        $order = OrderManagement::with('items')->first();
        expect(OrderManagement::count())->toBe(1)
            ->and($order->items)->toHaveCount(2)
            ->and($order->items->where('product_id', $feed->id))->toHaveCount(2);
    });
});

describe('retail orders', function () {
    it('stores a retail order without a broker or dealer', function () {
        $brand = mkOrdBrand();
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), [
            'order_type' => 'retail',
            'unique_order_id' => 'ORD/RETAIL/1',
            'brand_id' => $brand->id,
            'party_name' => 'Walk-in Party',
            'note' => 'Counter sale',
            'order_date' => '2026-11-28',
            'payment_status' => 'unpaid',
            'payment_type' => 'credit',
            'product_id' => [$product->id],
            'qty' => [8],
            'price' => ['90.00'],
        ])->assertRedirect(route('order.index'));

        $order = OrderManagement::first();
        expect($order->order_type)->toBe('retail')
            ->and($order->party_name)->toBe('Walk-in Party')
            ->and($order->broker_id)->toBeNull()
            ->and($order->dealer_id)->toBeNull()
            ->and($order->note)->toBe('Counter sale')
            ->and($order->items)->toHaveCount(1);
    });

    it('rejects a retail order with more than one product', function () {
        $brand = mkOrdBrand();
        $first = mkOrdProduct($brand->id);
        $second = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)->post(route('order.store'), [
            'order_type' => 'retail',
            'unique_order_id' => 'ORD/RETAIL/2',
            'brand_id' => $brand->id,
            'party_name' => 'Walk-in Party',
            'order_date' => '2026-11-28',
            'payment_status' => 'unpaid',
            'payment_type' => 'cash',
            'product_id' => [$first->id, $second->id],
            'qty' => [1, 1],
            'price' => ['10', '10'],
        ])->assertSessionHasErrors('product_id');
    });

    it('keeps a soda order on the soda path', function () {
        $brand = mkOrdBrand();
        $broker = mkOrdBroker();
        $dealer = mkOrdDealer($broker->id, $brand->id);
        $product = mkOrdProduct($brand->id);
        $actor = ordActor(['add-order']);

        actingAs($actor)
            ->post(route('order.store'), ordPayload($broker->id, $brand->id, $dealer->id, $product->id))
            ->assertRedirect(route('order.index'));

        expect(OrderManagement::first()->order_type)->toBe('soda');
    });
});
