<?php

use App\Models\RawMaterial;
use App\Models\RawMaterialCategory;
use App\Models\RawMaterialOrder;
use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use App\Models\Supplier;
use App\Models\SupplierBroker;
use App\Models\User;
use App\Support\RawMaterialOrderPriceBasis;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertSoftDeleted;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

// ─────────────────────────────────────────────
//  Helpers
// ─────────────────────────────────────────────

function rmoActor(array $perms = []): User
{
    $user = User::factory()->create(['status' => 1]);
    $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
    if (! empty($perms)) {
        grantPermissions($user, $perms);
    }

    return $user;
}

function mkRmoBroker(array $attrs = []): SupplierBroker
{
    return SupplierBroker::create(array_merge(['name' => 'SB-' . uniqid(), 'status' => 1], $attrs));
}

function mkRmoSupplier(int $brokerId, array $attrs = []): Supplier
{
    return Supplier::create(array_merge([
        'supplier_broker_id' => $brokerId,
        'name'               => 'Sup-' . uniqid(),
        'email'              => uniqid() . '@rmo.test',
        'status'             => 1,
    ], $attrs));
}

function mkRmoCategory(): RawMaterialCategory
{
    return RawMaterialCategory::create([
        'category_unique_id' => 'CAT-O-' . uniqid(),
        'name'               => 'RMOCat-' . uniqid(),
        'status'             => 1,
    ]);
}

function mkRmoMaterial(int $categoryId): RawMaterial
{
    return RawMaterial::create([
        'raw_material_unique_id'   => 'RM-O-' . uniqid(),
        'raw_material_category_id' => $categoryId,
        'name'                     => 'RMOMat-' . uniqid(),
        'unit'                     => 'Ton',
        'status'                   => 1,
    ]);
}

function mkRmoOrder(int $brokerId, int $supplierId, array $attrs = []): RawMaterialOrder
{
    return RawMaterialOrder::create(array_merge([
        'order_unique_id'    => 'ORD-' . uniqid(),
        'supplier_broker_id' => $brokerId,
        'supplier_id'        => $supplierId,
        'order_date'         => now()->toDateString(),
        'price_basis'        => RawMaterialOrderPriceBasis::FOR_GST,
        'status'             => 0,
    ], $attrs));
}

function mkRmoOrderItem(int $orderId, int $materialId, array $attrs = []): RawMaterialOrderItem
{
    return RawMaterialOrderItem::create(array_merge([
        'raw_material_order_id' => $orderId,
        'raw_material_id'       => $materialId,
        'total_qty'             => 10,
        'price'                 => 500,
        'other_expense'         => 0,
        'pending_qty'           => 10,
        'status'                => 0,
    ], $attrs));
}

function rmoPayload(int $brokerId, int $supplierId, int $materialId, array $overrides = []): array
{
    return array_merge([
        'order_unique_id'    => 'ORD-' . uniqid(),
        'supplier_broker_id' => $brokerId,
        'supplier_id'        => $supplierId,
        'supplier_order_id'  => null,
        'order_date'         => now()->toDateString(),
        'price_basis'        => RawMaterialOrderPriceBasis::FOR_GST,
        'advance_payment'    => '0',
        'raw_material_id'    => [$materialId],
        'total_qty'          => [10],
        'price'              => ['500.00'],
        'tax_percent'        => ['0'],
        'other_expense'      => ['0'],
        'tds_amount'         => ['0'],
    ], $overrides);
}

/** Full setup: broker → supplier → category → material → order */
function rmoSetup(): array
{
    $broker   = mkRmoBroker();
    $supplier = mkRmoSupplier($broker->id);
    $category = mkRmoCategory();
    $material = mkRmoMaterial($category->id);
    $order    = mkRmoOrder($broker->id, $supplier->id);
    $item     = mkRmoOrderItem($order->id, $material->id);

    return compact('broker', 'supplier', 'category', 'material', 'order', 'item');
}

// ─────────────────────────────────────────────

beforeEach(function () {
    foreach (['super admin', 'admin'] as $r) {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
    }
});

// ─────────────────────────────────────────────

describe('access-control', function () {
    it('redirects unauthenticated user from index', function () {
        get(route('raw-material.order.index'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from create', function () {
        get(route('raw-material.order.create'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from store', function () {
        $s = rmoSetup();
        post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id))
            ->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from show', function () {
        $s = rmoSetup();
        get(route('raw-material.order.show', $s['order']))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from edit', function () {
        $s = rmoSetup();
        get(route('raw-material.order.edit', $s['order']))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from destroy', function () {
        $s = rmoSetup();
        delete(route('raw-material.order.destroy', $s['order']))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from cancel', function () {
        $s = rmoSetup();
        patch(route('raw-material.order.cancel', $s['order']))->assertRedirect(route('login'));
    });

    it('returns 401 for unauthenticated orderItems JSON request', function () {
        $s = rmoSetup();
        getJson(route('raw-material.order.items', $s['order']))->assertUnauthorized();
    });

    it('returns 403 on index without view-raw-material-purchas-order', function () {
        actingAs(rmoActor())
            ->get(route('raw-material.order.index'))
            ->assertForbidden();
    });

    it('returns 200 on index with view-raw-material-purchas-order', function () {
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.index'))
            ->assertOk();
    });

    it('shows only active materials in the order list filter', function () {
        $category = mkRmoCategory();
        $active = mkRmoMaterial($category->id);
        $inactive = mkRmoMaterial($category->id);
        $inactive->update(['status' => 0, 'name' => 'InactiveMat-' . uniqid()]);

        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.index'))
            ->assertOk()
            ->assertSee('id="materialFilter"', false)
            ->assertSee($active->name, false)
            ->assertDontSee($inactive->name, false);
    });

    it('returns 403 on create without add-raw-material-purchas-order', function () {
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.create'))
            ->assertForbidden();
    });

    it('returns 403 on store without add-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor())
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id))
            ->assertForbidden();
    });

    it('returns 403 on show without view-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor())
            ->get(route('raw-material.order.show', $s['order']))
            ->assertForbidden();
    });

    it('returns 403 on edit without edit-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.edit', $s['order']))
            ->assertForbidden();
    });

    it('returns 403 on update without edit-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->put(route('raw-material.order.update', $s['order']), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id))
            ->assertForbidden();
    });

    it('returns 403 on cancel without edit-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertForbidden();
    });

    it('returns 403 on destroy without delete-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor())
            ->delete(route('raw-material.order.destroy', $s['order']))
            ->assertForbidden();
    });

    it('returns 403 on orderItems without view-raw-material-purchas-order', function () {
        $s = rmoSetup();
        actingAs(rmoActor())
            ->getJson(route('raw-material.order.items', $s['order']))
            ->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('index', function () {
    it('renders order index view with suppliers', function () {
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.index'))
            ->assertOk()
            ->assertViewIs('raw_material_order.index')
            ->assertViewHas('suppliers')
            ->assertViewHas('page_title')
            ->assertSee('Received Qty', false)
            ->assertSee('On Road Qty', false)
            ->assertSee('Pending Qty', false)
            ->assertSee('value="on_road"', false)
            ->assertSee('Write Off', false)
            ->assertSee('Price/kg', false)
            ->assertSee('>Materials<', false)
            ->assertSee('id="orderTotalQtyCard"', false)
            ->assertSee('id="orderPendingQtyCard"', false)
            ->assertSee('id="orderReceivedQtyCard"', false)
            ->assertDontSee('>Order ID<', false)
            ->assertDontSee('>Total Price<', false)
            ->assertDontSee('>Supplier Order ID<', false);

        actingAs(rmoActor(['view-raw-material-purchas-order', 'export-raw-material-purchas-order']))
            ->get(route('raw-material.order.index'))
            ->assertOk()
            ->assertSee('Export Orders', false)
            ->assertDontSee('Full Export', false);
    });

    it('returns DataTables JSON on AJAX request', function () {
        rmoSetup();
        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
    });

    it('lists received qty, pending qty and price per kg instead of order id and total price', function () {
        $s = rmoSetup();
        $s['item']->update(['received_qty' => 4, 'pending_qty' => 6, 'price' => 125.5]);

        $row = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('data.0');

        expect($row['received_qty'])->toBe(rmQtyFormat(4) . ' tons')
            ->and($row['pending_qty'])->toBe(rmQtyFormat(6) . ' tons')
            ->and($row['price_per_kg'])->toBe('₹ ' . number_format(125.5, 3))
            ->and($row['material_names'])->toBe($s['material']->name);
    });

    it('sums total, pending and received qty from the filtered order lines', function () {
        $s = rmoSetup();
        $s['item']->update(['received_qty' => 4, 'pending_qty' => 6]);

        $summary = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('qty_summary');

        expect((float) $summary['total'])->toEqual(10.0)
            ->and((float) $summary['pending'])->toEqual(6.0)
            ->and((float) $summary['received'])->toEqual(4.0);
    });

    it('subtracts on road qty from the pending qty card', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 4,
            'freight' => 0,
            'on_road_date' => now()->toDateString(),
            'status' => 0,
        ]);

        $summary = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('qty_summary');

        expect((float) $summary['pending'])->toEqual(6.0)
            ->and((float) $summary['received'])->toEqual(0.0);
    });

    it('filters orders by status in AJAX response', function () {
        $s = rmoSetup();
        mkRmoOrder($s['broker']->id, $s['supplier']->id, ['status' => 2]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['status' => 2]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('shows on road qty and subtracts it from pending qty', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 4,
            'freight' => 0,
            'on_road_date' => now()->toDateString(),
            'status' => 0,
        ]);

        $row = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('data.0');

        expect($row['on_road_qty'])->toBe(rmQtyFormat(4) . ' tons')
            ->and($row['pending_qty'])->toBe(rmQtyFormat(6) . ' tons')
            ->and($row['status'])->toContain('Pending');
    });

    it('shows On Road status when every remaining ton is on road', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 10,
            'freight' => 0,
            'on_road_date' => now()->toDateString(),
            'status' => 0,
        ]);

        $actor = rmoActor(['view-raw-material-purchas-order']);
        $row = actingAs($actor)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('data.0');

        expect($row['pending_qty'])->toBe(rmQtyFormat(0) . ' tons')
            ->and($row['status'])->toContain('On Road');

        $pending = actingAs($actor)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['status' => 0]))
            ->assertOk();
        $onRoad = actingAs($actor)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['status' => 'on_road']))
            ->assertOk();

        expect($pending->json('recordsFiltered'))->toBe(0)
            ->and($onRoad->json('recordsFiltered'))->toBe(1);
    });

    it('keeps a partly on road order in the pending filter', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 3,
            'freight' => 0,
            'on_road_date' => now()->toDateString(),
            'status' => 0,
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['status' => 0]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1)
            ->and($response->json('data.0.pending_qty'))->toBe(rmQtyFormat(7) . ' tons');
    });

    it('lists pending and every partially received order in the pending filter, cards and exports', function () {
        $s = rmoSetup();
        $makeOrder = function (string $code, int $status, float $received) use ($s) {
            // The export has no order ID, so each order gets its own supplier name.
            $supplier = mkRmoSupplier($s['broker']->id, ['name' => $code]);
            $order = mkRmoOrder($s['broker']->id, $supplier->id, ['order_unique_id' => $code]);
            $item = mkRmoOrderItem($order->id, $s['material']->id);
            DB::table('raw_material_order_items')->where('id', $item->id)
                ->update(['received_qty' => $received, 'pending_qty' => 10 - $received]);
            DB::table('raw_material_orders')->where('id', $order->id)->update(['status' => $status]);

            return [$order, $item];
        };
        $makeOrder('ORD-PARTIAL-OPEN', 1, 4);
        [$onRoadOrder, $onRoadItem] = $makeOrder('ORD-PARTIAL-ONROAD', 1, 7);
        $makeOrder('ORD-RECEIVED', 2, 10);
        $makeOrder('ORD-CANCELLED', 3, 0);
        $makeOrder('ORD-WRITTENOFF', 4, 0);
        // The whole remaining quantity of this partially received order is on road.
        DB::table('raw_material_receives')->insert([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $onRoadOrder->id,
            'raw_material_order_item_id' => $onRoadItem->id,
            'qty' => 3,
            'freight' => 0,
            'on_road_date' => now()->toDateString(),
            'status' => 0,
        ]);
        $expected = [$s['order']->order_unique_id, 'ORD-PARTIAL-OPEN', 'ORD-PARTIAL-ONROAD'];
        $hidden = ['ORD-RECEIVED', 'ORD-CANCELLED', 'ORD-WRITTENOFF'];

        actingAs(rmoActor(['view-raw-material-purchas-order', 'export-raw-material-purchas-order']));
        $list = fn (array $params) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', $params))
            ->assertOk();

        $pending = $list(['status' => 0]);
        $rows = collect($pending->json('data'))->keyBy('order_unique_id');
        expect($rows->keys()->all())->toEqualCanonicalizing($expected)
            ->and($rows['ORD-PARTIAL-OPEN']['status'])->toContain('Partially Received')
            ->and($rows['ORD-PARTIAL-ONROAD']['status'])->toContain('Partially Received')
            ->and($rows[$s['order']->order_unique_id]['status'])->toContain('Pending')
            ->and((float) $pending->json('qty_summary.total'))->toEqual(30.0)
            ->and((float) $pending->json('qty_summary.pending'))->toEqual(16.0)
            ->and((float) $pending->json('qty_summary.received'))->toEqual(11.0);

        // Other filters still combine with Pending, and Partially Received is unchanged.
        expect($list(['status' => 0, 'supplier_id' => mkRmoSupplier($s['broker']->id)->id])->json('recordsFiltered'))->toBe(0)
            ->and(collect($list(['status' => 1])->json('data'))->pluck('order_unique_id')->all())
            ->toEqualCanonicalizing(['ORD-PARTIAL-OPEN', 'ORD-PARTIAL-ONROAD']);

        $expected[0] = $s['supplier']->name;
        $pdfLines = null;
        \Illuminate\Support\Facades\View::composer('raw_material_order.pdf_orders_listing', function ($view) use (&$pdfLines) {
            $pdfLines = $view->getData()['lines'];
        });
        $this->get(route('raw-material.order.export-list-pdf', ['status' => 0]))->assertOk();
        expect(collect($pdfLines)->pluck(1)->all())->toEqualCanonicalizing($expected);

        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get(route('raw-material.order.export', ['status' => 0]))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded(
            'raw-material-orders-' . now()->format('Y-m-d') . '.xlsx',
            function ($export) use ($expected, $hidden) {
                $cells = collect($export->array())->flatten()->map(fn ($cell) => (string) $cell);

                return collect($expected)->every(fn ($code) => $cells->contains($code))
                    && collect($hidden)->every(fn ($code) => ! $cells->contains($code));
            }
        );
    });

    it('exports one row per order item with the parent order details', function () {
        $s = rmoSetup();
        $secondMaterial = mkRmoMaterial($s['category']->id);
        $secondItem = mkRmoOrderItem($s['order']->id, $secondMaterial->id, [
            'total_qty' => 4,
            'price' => 250,
            'tax_percent' => 5,
            'other_expense' => 20,
            'tds_amount' => 10,
            'total_price' => 1070,
            'pending_qty' => 4,
        ]);
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 2.5,
            'freight' => 100,
            'on_road_date' => '2026-08-01',
            'status' => 0,
        ]);
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 1,
            'freight' => 0,
            'received_date' => '2026-08-02',
            'status' => 1,
        ]);

        $order = $s['order']->fresh()->load(['supplier', 'supplierBroker', 'items.rawMaterial.category', 'receives']);
        $built = \App\Support\RawMaterialOrderExportRows::listing(collect([$order]));
        $headings = \App\Support\RawMaterialOrderExportRows::listingHeadings();

        expect($built['lines'])->toHaveCount(2)
            ->and($headings)->toBe([
                'Supplier Broker',
                'Supplier',
                'Raw Material',
                'Price Basis',
                'Order Date',
                'Total Qty',
                'Received Qty',
                'On Road Qty',
                'Pending Qty',
                'Write Off',
                'Price/kg',
                'Tax (%)',
                'Total Price',
            ])
            ->and($built['lines'][0])->toHaveCount(13)
            ->and($built['lines'][0][array_search('Supplier', $headings, true)])->toBe($s['supplier']->name)
            ->and($built['lines'][1][array_search('Supplier', $headings, true)])->toBe($s['supplier']->name)
            ->and($built['lines'][0][array_search('Raw Material', $headings, true)])->toBe($s['material']->name)
            ->and($built['lines'][1][array_search('Raw Material', $headings, true)])->toBe($secondMaterial->name)
            ->and($built['lines'][0][array_search('On Road Qty', $headings, true)])->toEqual(2.5)
            ->and($built['lines'][1][array_search('On Road Qty', $headings, true)])->toEqual(0)
            ->and($built['lines'][1][array_search('Price/kg', $headings, true)])->toBe('250.00')
            ->and($built['lines'][1][array_search('Tax (%)', $headings, true)])->toBe('5')
            ->and($built['lines'][1][array_search('Total Price', $headings, true)])->toBe(number_format((float) $secondItem->fresh()->total_price, 2, '.', ''));
    });

    it('lays out the order excel with a centred title, headings in row 2 and the summary below', function () {
        $s = rmoSetup();
        DB::table('raw_material_order_items')->where('id', $s['item']->id)->update(['price' => 35.25]);
        $second = mkRmoOrderItem($s['order']->id, mkRmoMaterial($s['category']->id)->id);
        DB::table('raw_material_order_items')->where('id', $second->id)->update(['price' => 35.125]);

        $response = actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export'))
            ->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getSheet(0);

        expect($sheet->getCell('A1')->getValue())->toBe('Raw Material Orders')
            ->and($sheet->getMergeCells())->toHaveKey('A1:M1')
            ->and($sheet->getStyle('A1')->getAlignment()->getHorizontal())->toBe('center')
            ->and($sheet->getStyle('A1')->getFill()->getStartColor()->getRGB())->toBe('E8F1FB')
            ->and($sheet->getCell('A2')->getValue())->toBe('Supplier Broker')
            ->and($sheet->getCell('M2')->getValue())->toBe('Total Price')
            ->and($sheet->getCell('N2')->getValue())->toBeNull()
            ->and($sheet->getAutoFilter()->getRange())->toBe('A2:M4')
            ->and($sheet->getFreezePane())->toBe('A3')
            ->and($sheet->getCell('K3')->getValue())->toBe(35.25)
            ->and($sheet->getCell('K3')->getFormattedValue())->toBe('35.25')
            ->and($sheet->getCell('K4')->getFormattedValue())->toBe('35.125')
            ->and($sheet->getCell('A6')->getValue())->toBe('Summary')
            ->and($sheet->getCell('A7')->getValue())->toBe('Total Qty');
    });

    it('filters orders by active material in AJAX response', function () {
        $s = rmoSetup();
        $otherMaterial = mkRmoMaterial($s['category']->id);
        $otherOrder = mkRmoOrder($s['broker']->id, $s['supplier']->id);
        mkRmoOrderItem($otherOrder->id, $otherMaterial->id);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['raw_material_id' => $s['material']->id]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('filters orders by supplier in AJAX response', function () {
        $s = rmoSetup();
        $otherSupplier = mkRmoSupplier($s['broker']->id);
        mkRmoOrder($s['broker']->id, $otherSupplier->id);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['supplier_id' => $s['supplier']->id]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('filters orders by search term in AJAX response', function () {
        rmoSetup();
        mkRmoOrder(mkRmoBroker()->id, mkRmoSupplier(mkRmoBroker()->id)->id, [
            'order_unique_id' => 'ORD-SEARCH-UNIQUE-999',
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', ['search' => ['value' => 'SEARCH-UNIQUE']]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('sorts orders by supplier name', function () {
        $first = rmoSetup();
        $first['supplier']->update(['name' => 'Zulu Supplier']);
        $broker = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id, ['name' => 'Alpha Supplier']);
        mkRmoOrder($broker->id, $supplier->id);

        $names = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index', [
                'columns' => [
                    3 => ['data' => 'supplier_name', 'name' => 'supplier_name', 'orderable' => 'true'],
                ],
                'order' => [['column' => 3, 'dir' => 'asc']],
            ]))
            ->assertOk()
            ->json('data');

        expect(collect($names)->pluck('supplier_name')->all())->toBe(['Alpha Supplier', 'Zulu Supplier']);
    });
});

// ─────────────────────────────────────────────

describe('create', function () {
    it('renders create view with required form data', function () {
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->get(route('raw-material.order.create'))
            ->assertOk()
            ->assertViewIs('raw_material_order.create')
            ->assertViewHas('order_unique_id')
            ->assertViewHas('suppliers')
            ->assertViewHas('categories')
            ->assertViewHas('supplier_brokers')
            ->assertViewHas('price_basis_options');
    });
});

// ─────────────────────────────────────────────

describe('store-validation', function () {
    it('rejects missing supplier_broker_id', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['supplier_broker_id' => '']))
            ->assertSessionHasErrors(['supplier_broker_id']);
    });

    it('rejects missing supplier_id', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['supplier_id' => '']))
            ->assertSessionHasErrors(['supplier_id']);
    });

    it('rejects supplier not belonging to the selected broker', function () {
        $broker1  = mkRmoBroker();
        $broker2  = mkRmoBroker();
        $supplier = mkRmoSupplier($broker1->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker2->id, $supplier->id, $material->id))
            ->assertSessionHasErrors(['supplier_id']);
    });

    it('rejects missing order_date', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['order_date' => '']))
            ->assertSessionHasErrors(['order_date']);
    });

    it('accepts a future order_date', function () {
        $s = rmoSetup();
        $future = now()->addDay()->toDateString();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['order_date' => $future]))
            ->assertRedirect(route('raw-material.order.index'));

        expect(RawMaterialOrder::latest('id')->first()->order_date->toDateString())->toBe($future);
    });

    it('rejects invalid price_basis', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['price_basis' => 'Invalid']))
            ->assertSessionHasErrors(['price_basis']);
    });

    it('stores a decimal total qty and prices it in kilograms', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-DEC-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'order_unique_id' => $orderId,
                'total_qty'       => ['10.5'],
                'price'           => ['500'],
            ]))
            ->assertRedirect(route('raw-material.order.index'));

        $order = RawMaterialOrder::where('order_unique_id', $orderId)->first();
        $item  = $order->items()->first();

        expect($item->total_qty)->toEqual(10.5)
            ->and($order->fresh()->total_qty)->toEqual(10.5)
            ->and((float) $item->total_price)->toEqual(10.5 * 1000 * 500);
    });

    it('rejects zero quantity', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['total_qty' => [0]]))
            ->assertSessionHasErrors(['total_qty.0']);
    });

    it('rejects tax percent above 100', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['tax_percent' => ['101']]))
            ->assertSessionHasErrors(['tax_percent.0']);
    });

    it('rejects negative TDS amount', function () {
        $s = rmoSetup();
        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id, ['tds_amount' => ['-1']]))
            ->assertSessionHasErrors(['tds_amount.0']);
    });
});

// ─────────────────────────────────────────────

describe('store-persistence', function () {
    it('creates order with items and redirects with success', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-TEST-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, ['order_unique_id' => $orderId]))
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_orders', ['order_unique_id' => $orderId]);
    });

    it('creates line items for the new order', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-ITEMS-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, ['order_unique_id' => $orderId]))
            ->assertRedirect();

        $order = RawMaterialOrder::where('order_unique_id', $orderId)->first();
        expect($order)->not->toBeNull()
            ->and($order->items()->count())->toBe(1)
            ->and($order->items()->first()->raw_material_id)->toBe($material->id);
    });

    it('stores tax, other expense, TDS and computed line total', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-TAX-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'order_unique_id' => $orderId,
                'total_qty'       => [10],
                'price'           => ['500'],
                'tax_percent'     => ['18'],
                'other_expense'   => ['1000'],
                'tds_amount'      => ['5000'],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $item = RawMaterialOrder::where('order_unique_id', $orderId)->first()?->items()->first();

        expect($item)->not->toBeNull()
            ->and((float) $item->tax_percent)->toBe(18.0)
            ->and((float) $item->other_expense)->toBe(1000.0)
            ->and((float) $item->tds_amount)->toBe(5000.0)
            ->and((float) $item->total_price)->toBe(5_896_000.0);
    });

    it('accepts Ex-Factory + GST price basis', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-EXF-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'order_unique_id' => $orderId,
                'price_basis'     => RawMaterialOrderPriceBasis::EX_FACTORY_GST,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        assertDatabaseHas('raw_material_orders', [
            'order_unique_id' => $orderId,
            'price_basis'     => RawMaterialOrderPriceBasis::EX_FACTORY_GST,
        ]);
    });

    it('stores null supplier_order_id when field is blank', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-SUPID-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'order_unique_id'   => $orderId,
                'supplier_order_id' => '',
            ]))
            ->assertRedirect();

        expect(RawMaterialOrder::where('order_unique_id', $orderId)->value('supplier_order_id'))->toBeNull();
    });

    it('stores advance_payment on create', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-ADV-' . uniqid();

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'order_unique_id' => $orderId,
                'advance_payment' => '15000.75',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        assertDatabaseHas('raw_material_orders', [
            'order_unique_id' => $orderId,
            'advance_payment' => 15000.75,
        ]);
    });

    it('defaults advance_payment to zero when omitted', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $orderId  = 'ORD-ADV0-' . uniqid();

        $payload = rmoPayload($broker->id, $supplier->id, $material->id, [
            'order_unique_id' => $orderId,
        ]);
        unset($payload['advance_payment']);

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect((float) RawMaterialOrder::where('order_unique_id', $orderId)->value('advance_payment'))->toBe(0.0);
    });

    it('rejects negative advance_payment', function () {
        $broker   = mkRmoBroker();
        $supplier = mkRmoSupplier($broker->id);
        $material = mkRmoMaterial(mkRmoCategory()->id);

        actingAs(rmoActor(['add-raw-material-purchas-order']))
            ->post(route('raw-material.order.store'), rmoPayload($broker->id, $supplier->id, $material->id, [
                'advance_payment' => '-1',
            ]))
            ->assertSessionHasErrors(['advance_payment']);
    });
});

// ─────────────────────────────────────────────

describe('show', function () {
    it('renders show view with order loaded', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.show', $s['order']))
            ->assertOk()
            ->assertViewIs('raw_material_order.show')
            ->assertViewHas('order');
    });

    it('eager loads supplier, items, and receives on show', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id'            => $s['material']->id,
            'raw_material_order_id'      => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty'                        => 2,
            'freight'                    => 0,
            'received_date'              => now()->toDateString(),
            'status'                     => 0,
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->get(route('raw-material.order.show', $s['order']));

        $order = $response->viewData('order');
        expect($order->relationLoaded('supplier'))->toBeTrue()
            ->and($order->relationLoaded('items'))->toBeTrue()
            ->and($order->relationLoaded('receives'))->toBeTrue()
            ->and($order->receives)->toHaveCount(1);
    });
});

// ─────────────────────────────────────────────

describe('edit', function () {
    it('renders edit view for pending order', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->get(route('raw-material.order.edit', $s['order']))
            ->assertOk()
            ->assertViewIs('raw_material_order.edit')
            ->assertViewHas('order')
            ->assertViewHas('old_rows');
    });

    it('redirects to show for non-pending (status != 0) order', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 1]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->get(route('raw-material.order.edit', $s['order']))
            ->assertRedirect(route('raw-material.order.show', $s['order']))
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('update', function () {
    it('rejects editing a non-pending order', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 2]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->put(route('raw-material.order.update', $s['order']), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id))
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('error');
    });

    it('updates pending order and redirects', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->put(route('raw-material.order.update', $s['order']), rmoPayload($s['broker']->id, $s['supplier']->id, $s['material']->id))
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('success');
    });

    it('replaces order line items on update', function () {
        $s = rmoSetup();
        $newMaterial = mkRmoMaterial($s['category']->id);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->put(route('raw-material.order.update', $s['order']), rmoPayload($s['broker']->id, $s['supplier']->id, $newMaterial->id))
            ->assertRedirect();

        $items = $s['order']->fresh()->items;
        expect($items)->toHaveCount(1)
            ->and($items->first()->raw_material_id)->toBe($newMaterial->id);
    });

    it('updates advance_payment on pending order', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->put(route('raw-material.order.update', $s['order']), rmoPayload(
                $s['broker']->id,
                $s['supplier']->id,
                $s['material']->id,
                ['advance_payment' => '25000.00']
            ))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect((float) $s['order']->fresh()->advance_payment)->toBe(25000.0);
    });
});

// ─────────────────────────────────────────────

describe('updateAdvancePayment', function () {
    it('updates advance payment on a partially received order', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 1, 'total_price' => 100000, 'advance_payment' => 0]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.update-advance-payment', $s['order']), [
                'advance_payment' => '40000.50',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        expect((float) $s['order']->fresh()->advance_payment)->toBe(40000.5)
            ->and($s['order']->fresh()->remainingAmount())->toBe(59999.5);
    });

    it('blocks advance payment update on cancelled order', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 3]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.update-advance-payment', $s['order']), [
                'advance_payment' => '1000',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('cancel', function () {
    it('cancels pending order (status=0)', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertRedirect()
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_orders', ['id' => $s['order']->id, 'status' => 3]);
    });

    it('cancels order line items when order is cancelled', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertRedirect();

        assertDatabaseHas('raw_material_order_items', ['id' => $s['item']->id, 'status' => 3]);
    });

    it('cancels partially-received order (status=1)', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 1]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertRedirect()
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_orders', ['id' => $s['order']->id, 'status' => 3]);
    });

    it('blocks cancelling an already cancelled order (status=3)', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 3]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertRedirect()
            ->assertSessionHas('error');
    });

    it('blocks cancelling a fully-received order (status=2)', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 2]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.cancel', $s['order']))
            ->assertRedirect()
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('destroy', function () {
    it('deletes order with no receives and redirects', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['delete-raw-material-purchas-order']))
            ->delete(route('raw-material.order.destroy', $s['order']))
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('success');

        assertSoftDeleted('raw_material_orders', ['id' => $s['order']->id]);
    });

    it('deletes selected orders that have no receives', function () {
        $first = rmoSetup();
        $second = rmoSetup();

        actingAs(rmoActor(['delete-raw-material-purchas-order']))
            ->postJson(route('raw-material.order.bulk-delete'), [
                'ids' => [$first['order']->id, $second['order']->id],
            ])
            ->assertOk()
            ->assertJson(['message' => 'Selected orders deleted successfully.']);

        assertSoftDeleted('raw_material_orders', ['id' => $first['order']->id]);
        assertSoftDeleted('raw_material_orders', ['id' => $second['order']->id]);
    });

    it('blocks bulk delete when any selected order has receives', function () {
        $open = rmoSetup();
        $received = rmoSetup();

        RawMaterialReceive::create([
            'raw_material_id'            => $received['material']->id,
            'raw_material_order_id'      => $received['order']->id,
            'raw_material_order_item_id' => $received['item']->id,
            'qty'                        => 5,
            'freight'                    => 0,
            'received_date'              => now()->toDateString(),
            'status'                     => 0,
        ]);

        actingAs(rmoActor(['delete-raw-material-purchas-order']))
            ->postJson(route('raw-material.order.bulk-delete'), [
                'ids' => [$open['order']->id, $received['order']->id],
            ])
            ->assertStatus(422)
            ->assertJson(['blocked' => true]);

        expect(RawMaterialOrder::find($open['order']->id))->not->toBeNull();
        expect(RawMaterialOrder::find($received['order']->id))->not->toBeNull();
    });

    it('blocks delete when receives exist for this order', function () {
        $s = rmoSetup();

        RawMaterialReceive::create([
            'raw_material_id'            => $s['material']->id,
            'raw_material_order_id'      => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty'                        => 5,
            'freight'                    => 0,
            'received_date'              => now()->toDateString(),
            'status'                     => 0,
        ]);

        actingAs(rmoActor(['delete-raw-material-purchas-order']))
            ->delete(route('raw-material.order.destroy', $s['order']))
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('error');

        assertDatabaseHas('raw_material_orders', ['id' => $s['order']->id, 'deleted_at' => null]);
    });
});

// ─────────────────────────────────────────────

describe('orderItems', function () {
    it('returns JSON list of pending order items', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.items', $s['order']))
            ->assertOk()
            ->assertJsonStructure([['id', 'label', 'raw_material_id', 'pending_qty']]);
    });

    it('excludes items when ordered qty is fully covered by receives', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_order_id'      => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'raw_material_id'            => $s['material']->id,
            'qty'                        => 10,
            'freight'                    => 0,
            'status'                     => 0,
            'received_date'              => now()->toDateString(),
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.items', $s['order']));

        expect($response->json())->toBeEmpty();
    });

    it('shows pending in label after subtracting on-road and received qty', function () {
        $s = rmoSetup(10);
        RawMaterialReceive::create([
            'raw_material_order_id'      => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'raw_material_id'            => $s['material']->id,
            'qty'                        => 3,
            'freight'                    => 0,
            'status'                     => 0,
            'received_date'              => now()->toDateString(),
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.items', $s['order']))
            ->assertOk();

        expect($response->json())->toHaveCount(1)
            ->and($response->json()[0]['pending_qty'])->toBe(7)
            ->and($response->json()[0]['ordered_remaining'])->toBe(7)
            ->and($response->json()[0]['label'])->toContain('Pending: 7 tons');
    });

    it('still lists items with open ordered remaining even if pending_qty column is zero', function () {
        $s = rmoSetup();
        $s['item']->update([
            'pending_qty'  => 0,
            'received_qty' => 0,
            'status'       => 0,
        ]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.items', $s['order']));

        expect($response->json())->toHaveCount(1)
            ->and($response->json()[0]['ordered_remaining'])->toBe(10)
            ->and($response->json()[0]['pending_qty'])->toBe(10);
    });

    it('excludes cancelled line items', function () {
        $s = rmoSetup();
        $s['item']->update(['status' => 3]);

        $response = actingAs(rmoActor(['view-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.items', $s['order']));

        expect($response->json())->toBeEmpty();
    });
});

// ─────────────────────────────────────────────

describe('export', function () {
    it('returns 403 without export-raw-material-purchas-order permission', function () {
        actingAs(rmoActor())
            ->get(route('raw-material.order.export'))
            ->assertForbidden();
    });

    it('returns excel download with permission', function () {
        rmoSetup();
        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    });

    it('returns single-order excel download with permission', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-order-excel', $s['order']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    });

    it('returns purchase order pdf download with permission', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.exportPdf', $s['order']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });

    it('returns 403 for single-order export without permission', function () {
        $s = rmoSetup();

        actingAs(rmoActor())
            ->get(route('raw-material.order.export-order-excel', $s['order']))
            ->assertForbidden();
    });

    it('returns PDF order list download with permission and records', function () {
        rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-list-pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });

    it('applies the material filter to the PDF list export', function () {
        $s = rmoSetup();
        $otherMaterial = mkRmoMaterial($s['category']->id);

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-list-pdf', ['raw_material_id' => $otherMaterial->id]))
            ->assertRedirect()
            ->assertSessionHas('error');
    });

    it('redirects with error when no orders exist for PDF list export', function () {
        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-list-pdf'))
            ->assertRedirect()
            ->assertSessionHas('error');
    });

    it('returns 403 for PDF list export without permission', function () {
        actingAs(rmoActor())
            ->get(route('raw-material.order.export-list-pdf'))
            ->assertForbidden();
    });

    it('returns full Excel download with permission', function () {
        rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-full'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    });

    it('returns 403 for full export without permission', function () {
        actingAs(rmoActor())
            ->get(route('raw-material.order.export-full'))
            ->assertForbidden();
    });

    it('returns full PDF download with permission', function () {
        rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-full-pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });

    it('returns 403 for full PDF export without permission', function () {
        actingAs(rmoActor())
            ->get(route('raw-material.order.export-full-pdf'))
            ->assertForbidden();
    });

    it('returns single-order full PDF download with permission', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-order-pdf', $s['order']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });

    it('returns 403 for single-order PDF export without permission', function () {
        $s = rmoSetup();

        actingAs(rmoActor())
            ->get(route('raw-material.order.export-order-pdf', $s['order']))
            ->assertForbidden();
    });

    it('redirects with success when full Excel export is queued (count > 1000)', function () {
        \Illuminate\Support\Facades\Queue::fake();

        $broker   = SupplierBroker::create(['name' => 'SB-EXQ-' . uniqid(), 'status' => 1]);
        $supplier = Supplier::create([
            'supplier_broker_id' => $broker->id,
            'name'               => 'Sup-EXQ-' . uniqid(),
            'email'              => uniqid() . '@exq.test',
            'status'             => 1,
        ]);

        $rows = array_map(fn ($i) => [
            'order_unique_id' => 'RMO-EXQ-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
            'supplier_id'     => $supplier->id,
            'order_date'      => '2026-01-01',
            'status'          => 0,
            'created_at'      => now(),
            'updated_at'      => now(),
        ], range(1, 1001));

        DB::table('raw_material_orders')->insert($rows);

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-full'))
            ->assertRedirect()
            ->assertSessionHas('success');
    });

    it('queues ExportRawMaterialFullPdfJob when order count exceeds 1000', function () {
        Bus::fake();

        $broker   = SupplierBroker::create(['name' => 'SB-BULK-' . uniqid(), 'status' => 1]);
        $supplier = Supplier::create([
            'supplier_broker_id' => $broker->id,
            'name'               => 'Sup-BULK-' . uniqid(),
            'email'              => uniqid() . '@bulk.test',
            'status'             => 1,
        ]);

        $rows = array_map(fn ($i) => [
            'order_unique_id' => 'RMO-BULK-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
            'supplier_id'     => $supplier->id,
            'order_date'      => '2026-01-01',
            'status'          => 0,
            'created_at'      => now(),
            'updated_at'      => now(),
        ], range(1, 1001));

        DB::table('raw_material_orders')->insert($rows);

        actingAs(rmoActor(['export-raw-material-purchas-order']))
            ->get(route('raw-material.order.export-full-pdf'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Bus::assertDispatched(\App\Jobs\ExportRawMaterialFullPdfJob::class);
    });
});

// ─────────────────────────────────────────────

describe('model-methods', function () {
    it('isEditable returns true for pending order (status=0)', function () {
        $s = rmoSetup();
        expect($s['order']->isEditable())->toBeTrue();
    });

    it('isEditable returns false for non-pending order', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 1]);
        expect($s['order']->fresh()->isEditable())->toBeFalse();
    });

    it('statusBadge contains Pending for status=0', function () {
        $s = rmoSetup();
        expect($s['order']->statusBadge())->toContain('Pending');
    });

    it('statusBadge contains Partially Received for status=1', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 1]);
        expect($s['order']->fresh()->statusBadge())->toContain('Partially Received');
    });

    it('statusBadge contains Received for status=2', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 2]);
        expect($s['order']->fresh()->statusBadge())->toContain('Received');
    });

    it('statusBadge contains Cancelled for status=3', function () {
        $s = rmoSetup();
        $s['order']->update(['status' => 3]);
        expect($s['order']->fresh()->statusBadge())->toContain('Cancelled');
    });

    it('has many items', function () {
        $s = rmoSetup();
        expect($s['order']->items()->count())->toBeGreaterThanOrEqual(1);
    });

    it('belongs to supplier and supplierBroker', function () {
        $s = rmoSetup();
        expect($s['order']->supplier->id)->toBe($s['supplier']->id);
        expect($s['order']->supplierBroker->id)->toBe($s['broker']->id);
    });
});

function rmoImportFile(array $rows): \Illuminate\Http\UploadedFile
{
    $headings = \App\Exports\RawMaterialOrderImportSampleExport::headings();
    $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet->getActiveSheet()->fromArray(array_merge([$headings], $rows), null, 'A1');
    $path = tempnam(sys_get_temp_dir(), 'rmoimp') . '.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);

    return new \Illuminate\Http\UploadedFile(
        $path,
        'raw-material-orders.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

describe('raw material order import', function () {
    it('downloads the sample workbook', function () {
        $actor = rmoActor(['add-raw-material-purchas-order']);

        $response = actingAs($actor)
            ->get(route('raw-material.order.import-sample'))
            ->assertOk()
            ->assertDownload('raw-material-order-import-sample.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'rmosample');
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheetByName('Orders');

        expect($sheet->getComment('C1')->getText()->getPlainText())->toContain('supplier broker')
            ->and($sheet->getComment('F1')->getText()->getPlainText())->toContain('FOR + GST');
    });

    it('imports two material lines as one order', function () {
        $broker = mkRmoBroker(['name' => 'Import SB']);
        $supplier = mkRmoSupplier($broker->id, ['name' => 'Import Supplier']);
        $category = mkRmoCategory();
        $maize = mkRmoMaterial($category->id);
        $maize->update(['name' => 'Import Maize']);
        $bran = mkRmoMaterial($category->id);
        $bran->update(['name' => 'Import Bran']);
        $actor = rmoActor(['add-raw-material-purchas-order']);
        $today = now()->toDateString();

        $file = rmoImportFile([
            ['1', $today, 'Import SB', 'Import Supplier', 'SUP-1', 'FOR + GST', 1000, 'Import Maize', 2.5, 20, 5, 0, 0],
            ['1', $today, 'Import SB', 'Import Supplier', 'SUP-1', 'FOR + GST', 1000, 'Import Bran', 1, 30, 0, 10, 0],
        ]);

        actingAs($actor)
            ->post(route('raw-material.order.import'), ['file' => $file])
            ->assertRedirect(route('raw-material.order.index'));

        $order = RawMaterialOrder::with('items')->first();
        expect($order)->not->toBeNull()
            ->and($order->order_unique_id)->toStartWith('RMO/')
            ->and((int) $order->supplier_id)->toBe((int) $supplier->id)
            ->and($order->price_basis)->toBe('FOR + GST')
            ->and((float) $order->advance_payment)->toBe(1000.0)
            ->and($order->items)->toHaveCount(2);
    });

    it('imports nothing when the price basis is invalid', function () {
        $broker = mkRmoBroker(['name' => 'Import SB']);
        mkRmoSupplier($broker->id, ['name' => 'Import Supplier']);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $material->update(['name' => 'Import Maize']);
        $actor = rmoActor(['add-raw-material-purchas-order']);

        $file = rmoImportFile([
            ['1', now()->toDateString(), 'Import SB', 'Import Supplier', '', 'Wrong basis', 0, 'Import Maize', 1, 20, 0, 0, 0],
        ]);

        actingAs($actor)
            ->from(route('raw-material.order.index'))
            ->post(route('raw-material.order.import'), ['file' => $file])
            ->assertRedirect(route('raw-material.order.index'))
            ->assertSessionHas('error');

        expect(RawMaterialOrder::count())->toBe(0);
    });

    it('imports an order dated in the future', function () {
        $broker = mkRmoBroker(['name' => 'Import SB']);
        mkRmoSupplier($broker->id, ['name' => 'Import Supplier']);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $material->update(['name' => 'Import Maize']);
        $actor = rmoActor(['add-raw-material-purchas-order']);
        $future = now()->addDays(5)->toDateString();

        $file = rmoImportFile([
            ['1', $future, 'Import SB', 'Import Supplier', '', 'FOR + GST', 0, 'Import Maize', 1, 20, 0, 0, 0],
        ]);

        actingAs($actor)
            ->post(route('raw-material.order.import'), ['file' => $file])
            ->assertRedirect(route('raw-material.order.index'));

        expect(RawMaterialOrder::first()->order_date->toDateString())->toBe($future);
    });

    it('allows the same raw material on two order groups', function () {
        $broker = mkRmoBroker(['name' => 'Import SB']);
        mkRmoSupplier($broker->id, ['name' => 'Import Supplier']);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $material->update(['name' => 'Import Maize']);
        $actor = rmoActor(['add-raw-material-purchas-order']);
        $today = now()->toDateString();

        $file = rmoImportFile([
            ['1', $today, 'Import SB', 'Import Supplier', 'SUP-1', 'FOR + GST', 0, 'Import Maize', 2, 20, 0, 0, 0],
            ['2', $today, 'Import SB', 'Import Supplier', 'SUP-2', 'Ex-Factory + GST', 0, 'Import Maize', 1, 22, 0, 0, 0],
        ]);

        actingAs($actor)
            ->post(route('raw-material.order.import'), ['file' => $file])
            ->assertRedirect(route('raw-material.order.index'));

        expect(RawMaterialOrder::count())->toBe(2);
        expect(RawMaterialOrderItem::where('raw_material_id', $material->id)->count())->toBe(2);
    });

    it('allows the same raw material twice inside one order group', function () {
        $broker = mkRmoBroker(['name' => 'Import SB']);
        mkRmoSupplier($broker->id, ['name' => 'Import Supplier']);
        $material = mkRmoMaterial(mkRmoCategory()->id);
        $material->update(['name' => 'Import Maize']);
        $actor = rmoActor(['add-raw-material-purchas-order']);
        $today = now()->toDateString();

        $file = rmoImportFile([
            ['1', $today, 'Import SB', 'Import Supplier', 'SUP-1', 'FOR + GST', 0, 'Import Maize', 2, 20, 0, 0, 0],
            ['1', $today, 'Import SB', 'Import Supplier', 'SUP-1', 'FOR + GST', 0, 'Import Maize', 1, 22, 0, 0, 0],
        ]);

        actingAs($actor)
            ->post(route('raw-material.order.import'), ['file' => $file])
            ->assertRedirect(route('raw-material.order.index'));

        $order = RawMaterialOrder::with('items')->first();
        expect(RawMaterialOrder::count())->toBe(1)
            ->and($order->items)->toHaveCount(2)
            ->and($order->items->where('raw_material_id', $material->id))->toHaveCount(2);
    });
});

describe('write-off', function () {
    it('writes off the whole unordered balance and does not add stock', function () {
        $s = rmoSetup();

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.write-off', $s['order']), [
                'raw_material_order_item_id' => $s['item']->id,
                'write_off_qty' => 10,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $item = $s['item']->fresh();
        expect((float) $item->write_off_qty)->toEqual(10)
            ->and((float) $item->pending_qty)->toEqual(0)
            ->and((float) $item->received_qty)->toEqual(0)
            ->and((int) $item->status)->toBe(4)
            ->and((int) $s['order']->fresh()->status)->toBe(4)
            ->and((float) $item->pendingAmount())->toEqual(0)
            ->and((float) $s['material']->fresh()->total_stock)->toEqual(0);
    });

    it('marks a partly received line written off when the rest is written off', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 4,
            'freight' => 0,
            'received_date' => now()->toDateString(),
            'status' => 1,
        ]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patch(route('raw-material.order.write-off', $s['order']), [
                'raw_material_order_item_id' => $s['item']->id,
                'write_off_qty' => 6,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $item = $s['item']->fresh();
        expect((float) $item->received_qty)->toEqual(4)
            ->and((float) $item->pending_qty)->toEqual(0)
            ->and((float) $item->write_off_qty)->toEqual(6)
            ->and((int) $item->status)->toBe(4)
            ->and((int) $s['order']->fresh()->status)->toBe(4)
            ->and((float) $s['material']->fresh()->total_stock)->toEqual(4);
    });

    it('rejects a write off that includes quantity still on road', function () {
        $s = rmoSetup();
        RawMaterialReceive::create([
            'raw_material_id' => $s['material']->id,
            'raw_material_order_id' => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty' => 3,
            'freight' => 0,
            'status' => 0,
        ]);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->from(route('raw-material.order.show', $s['order']))
            ->patch(route('raw-material.order.write-off', $s['order']), [
                'raw_material_order_item_id' => $s['item']->id,
                'write_off_qty' => 8,
            ])
            ->assertRedirect(route('raw-material.order.show', $s['order']))
            ->assertSessionHasErrors('write_off_qty');

        expect((float) $s['item']->fresh()->write_off_qty)->toEqual(0)
            ->and((float) $s['item']->fresh()->pending_qty)->toEqual(10);
    });

    it('offers write off from the orders listing and saves a line from that action', function () {
        $s = rmoSetup();

        $row = actingAs(rmoActor(['view-raw-material-purchas-order', 'edit-raw-material-purchas-order']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.order.index'))
            ->assertOk()
            ->json('data.0');

        expect($row['action'])->toContain('Write Off')
            ->and($row['action'])->toContain(route('raw-material.order.write-off-lines', $s['order']));

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->getJson(route('raw-material.order.write-off-lines', $s['order']))
            ->assertOk()
            ->assertJsonPath('lines.0.id', $s['item']->id)
            ->assertJsonPath('lines.0.max', '10')
            ->assertJsonPath('lines.0.editable', true);

        actingAs(rmoActor(['edit-raw-material-purchas-order']))
            ->patchJson(route('raw-material.order.write-off', $s['order']), [
                'raw_material_order_item_id' => $s['item']->id,
                'write_off_qty' => 2.5,
            ])
            ->assertOk()
            ->assertJsonPath('line.write_off_qty', '2.5')
            ->assertJsonPath('line.pending_qty', '7.5');

        expect((float) $s['item']->fresh()->write_off_qty)->toEqual(2.5)
            ->and((float) $s['item']->fresh()->pending_qty)->toEqual(7.5);
    });
});
