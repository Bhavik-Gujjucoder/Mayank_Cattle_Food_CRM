<?php

use App\Models\RawMaterial;
use App\Models\RawMaterialCategory;
use App\Models\RawMaterialOrder;
use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use App\Models\Supplier;
use App\Models\SupplierBroker;
use App\Models\User;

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

function rmrActor(array $perms = []): User
{
    $user = User::factory()->create(['status' => 1]);
    $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
    if (! empty($perms)) {
        grantPermissions($user, $perms);
    }

    return $user;
}

/** Build a complete receive scenario: broker → supplier → category → material → order → orderItem */
function rmrSetup(float $pendingQty = 10): array
{
    $broker   = SupplierBroker::create(['name' => 'SBR-' . uniqid(), 'status' => 1]);
    $supplier = Supplier::create([
        'supplier_broker_id' => $broker->id,
        'name'               => 'SupR-' . uniqid(),
        'email'              => uniqid() . '@rmr.test',
        'status'             => 1,
    ]);
    $category = RawMaterialCategory::create([
        'category_unique_id' => 'CATR-' . uniqid(),
        'name'               => 'RMRCat-' . uniqid(),
        'status'             => 1,
    ]);
    $material = RawMaterial::create([
        'raw_material_unique_id'   => 'RMR-' . uniqid(),
        'raw_material_category_id' => $category->id,
        'name'                     => 'RMRMat-' . uniqid(),
        'unit'                     => 'Ton',
        'status'                   => 1,
    ]);
    $order = RawMaterialOrder::create([
        'order_unique_id'    => 'ORDR-' . uniqid(),
        'supplier_broker_id' => $broker->id,
        'supplier_id'        => $supplier->id,
        'order_date'         => now()->toDateString(),
        'price_basis'        => 'FOR + GST',
        'status'             => 0,
    ]);
    $item = $order->items()->create([
        'raw_material_id' => $material->id,
        'total_qty'       => $pendingQty,
        'price'           => 500,
        'other_expense'   => 0,
        'pending_qty'     => $pendingQty,
        'status'          => 0,
    ]);

    return compact('broker', 'supplier', 'category', 'material', 'order', 'item');
}

function rmrReceive(array $s, array $attrs = []): RawMaterialReceive
{
    return RawMaterialReceive::create(array_merge([
        'raw_material_id'            => $s['material']->id,
        'raw_material_order_id'      => $s['order']->id,
        'raw_material_order_item_id' => $s['item']->id,
        'qty'                        => 5,
        'freight'                    => 0,
        'on_road_date'               => now()->toDateString(),
        'received_date'              => now()->toDateString(),
        'status'                     => 0,
    ], $attrs));
}

function rmrPayload(array $s, array $overrides = []): array
{
    return array_merge([
        'raw_material_order_id'      => $s['order']->id,
        'raw_material_order_item_id' => $s['item']->id,
        'qty'                        => 5,
        'freight'                    => 100,
        'on_road_date'               => now()->toDateString(),
        'received_date'              => now()->toDateString(),
        'status'                     => 0,
    ], $overrides);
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
        get(route('raw-material.receive.index'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from create', function () {
        get(route('raw-material.receive.create'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from store', function () {
        $s = rmrSetup();
        post(route('raw-material.receive.store'), rmrPayload($s))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from show', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        get(route('raw-material.receive.show', $receive))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from edit', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        get(route('raw-material.receive.edit', $receive))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from destroy', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        delete(route('raw-material.receive.destroy', $receive))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from markReceived', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        patch(route('raw-material.receive.markReceived', $receive))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from cancel', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        patch(route('raw-material.receive.cancel', $receive))->assertRedirect(route('login'));
    });

    it('returns 403 on index without view-raw-material-receive', function () {
        actingAs(rmrActor())
            ->get(route('raw-material.receive.index'))
            ->assertForbidden();
    });

    it('returns 200 on index with view-raw-material-receive', function () {
        actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.index'))
            ->assertOk();
    });

    it('returns 403 on create without add-raw-material-receive', function () {
        actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.create'))
            ->assertForbidden();
    });

    it('returns 403 on store without add-raw-material-receive', function () {
        $s = rmrSetup();
        actingAs(rmrActor())
            ->post(route('raw-material.receive.store'), rmrPayload($s))
            ->assertForbidden();
    });

    it('returns 403 on show without view-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor())
            ->get(route('raw-material.receive.show', $receive))
            ->assertForbidden();
    });

    it('returns 403 on edit without edit-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.edit', $receive))
            ->assertForbidden();
    });

    it('returns 403 on update without edit-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor(['view-raw-material-receive']))
            ->put(route('raw-material.receive.update', $receive), rmrPayload($s))
            ->assertForbidden();
    });

    it('returns 403 on markReceived without edit-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor(['view-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertForbidden();
    });

    it('returns 403 on cancel without edit-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor(['view-raw-material-receive']))
            ->patch(route('raw-material.receive.cancel', $receive))
            ->assertForbidden();
    });

    it('returns 403 on destroy without delete-raw-material-receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        actingAs(rmrActor())
            ->delete(route('raw-material.receive.destroy', $receive))
            ->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('index', function () {
    it('renders receive index view with raw materials and orders', function () {
        $html = actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.index'))
            ->assertOk()
            ->assertViewIs('raw_material_receive.index')
            ->assertViewHas('raw_materials')
            ->assertViewHas('orders')
            ->assertViewHas('page_title')
            ->assertSee('Price / Amount', false)
            ->assertSee('Transport', false)
            ->assertSee('Vehicle No', false)
            ->assertSee('>Payment<', false)
            ->assertSee('Bill No', false)
            ->assertSee('On Road Date', false)
            ->assertSee('On Road Qty', false)
            ->assertSee('id="receivedQtyCard"', false)
            ->assertDontSee('>Order ID<', false)
            ->assertDontSee('>Supplier Order ID<', false)
            ->assertDontSee('>Category<', false)
            ->getContent();

        expect(strpos($html, '>Transport</th>'))->toBeLessThan(strpos($html, '>Vehicle No</th>'));
    });

    it('returns DataTables JSON on AJAX request', function () {
        $s = rmrSetup();
        rmrReceive($s);
        actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index'))
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered', 'qty_summary']);
    });

    it('sums on road and received qty and leaves cancelled qty out of the cards', function () {
        $s = rmrSetup();
        rmrReceive($s, ['status' => 0, 'qty' => 3, 'received_date' => null]);
        rmrReceive($s, ['status' => 1, 'qty' => 4]);
        rmrReceive($s, ['status' => 2, 'qty' => 9]);

        $summary = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index'))
            ->assertOk()
            ->json('qty_summary');

        expect((float) $summary['on_road'])->toEqual(3.0)
            ->and((float) $summary['received'])->toEqual(4.0);

        $row = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index'))
            ->json('data.0');

        expect($row)->toHaveKeys(['transport', 'bill_no', 'on_road_date', 'received_date']);
    });

    it('filters receives by status in AJAX response', function () {
        $s = rmrSetup();
        rmrReceive($s, ['status' => 0]);
        rmrReceive($s, ['status' => 1]);

        $response = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', ['status' => 1]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('filters receives by raw material in AJAX response', function () {
        $s = rmrSetup();
        rmrReceive($s);

        $other = rmrSetup();
        rmrReceive($other);

        $response = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', ['raw_material_id' => $s['material']->id]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('filters receives by search term in AJAX response', function () {
        $s = rmrSetup();
        $s['order']->update(['order_unique_id' => 'ORDR-SEARCH-UNIQUE-777']);
        rmrReceive($s);

        $response = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', ['search' => ['value' => 'SEARCH-UNIQUE']]))
            ->assertOk();

        expect($response->json('recordsFiltered'))->toBe(1);
    });

    it('sorts receives by quantity', function () {
        $s = rmrSetup();
        rmrReceive($s, ['qty' => 9]);
        rmrReceive($s, ['qty' => 2]);

        $qty = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', [
                'columns' => [
                    4 => ['data' => 'qty', 'name' => 'qty', 'orderable' => 'true'],
                ],
                'order' => [['column' => 4, 'dir' => 'asc']],
            ]))
            ->assertOk()
            ->json('data');

        expect(collect($qty)->pluck('qty')->all())->toBe([rmQtyFormat(2), rmQtyFormat(9)]);
    });

    it('sorts receives by supplier name', function () {
        $zulu = rmrSetup();
        $zulu['supplier']->update(['name' => 'Zulu Supplier']);
        rmrReceive($zulu);
        $alpha = rmrSetup();
        $alpha['supplier']->update(['name' => 'Alpha Supplier']);
        rmrReceive($alpha);

        $names = actingAs(rmrActor(['view-raw-material-receive']))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', [
                'columns' => [
                    2 => ['data' => 'supplier_name', 'name' => 'supplier_name', 'orderable' => 'true'],
                ],
                'order' => [['column' => 2, 'dir' => 'asc']],
            ]))
            ->assertOk()
            ->json('data');

        expect(collect($names)->pluck('supplier_name')->all())->toBe(['Alpha Supplier', 'Zulu Supplier']);
    });
});

// ─────────────────────────────────────────────

describe('create', function () {
    it('renders create view with orders', function () {
        actingAs(rmrActor(['add-raw-material-receive']))
            ->get(route('raw-material.receive.create'))
            ->assertOk()
            ->assertViewIs('raw_material_receive.create')
            ->assertViewHas('supplier_brokers')
            ->assertViewHas('suppliers')
            ->assertViewHas('receivable_orders');
    });

    it('hides orders whose total qty is already fully covered', function () {
        $open = rmrSetup(10);
        $full = rmrSetup(5);
        rmrReceive($full, ['qty' => 5, 'status' => 0]);

        $response = actingAs(rmrActor(['add-raw-material-receive']))
            ->get(route('raw-material.receive.create'))
            ->assertOk();

        $orderIds = collect($response->viewData('receivable_orders'))->pluck('id');

        expect($orderIds)->toContain($open['order']->id)
            ->and($orderIds)->not->toContain($full['order']->id);
    });

    it('create form includes active supplier broker cascade data', function () {
        $s = rmrSetup();

        $response = actingAs(rmrActor(['add-raw-material-receive']))
            ->get(route('raw-material.receive.create'))
            ->assertOk()
            ->assertSee('Supplier Broker', false)
            ->assertSee('id="receive_supplier_broker_id"', false)
            ->assertSee('id="receive_supplier_id"', false)
            ->assertSee('name="transport"', false);

        $brokerIds = $response->viewData('supplier_brokers')->pluck('id');
        expect($brokerIds)->toContain($s['broker']->id);
    });
});

// ─────────────────────────────────────────────

describe('store-validation', function () {
    it('rejects missing order id', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['raw_material_order_id' => '']))
            ->assertSessionHasErrors(['raw_material_order_id']);
    });

    it('rejects missing order item id', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['raw_material_order_item_id' => '']))
            ->assertSessionHasErrors(['raw_material_order_item_id']);
    });

    it('rejects zero qty', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 0]))
            ->assertSessionHasErrors(['qty']);
    });

    it('allows qty exceeding pending_qty and tracks extra qty', function () {
        $s = rmrSetup(5);

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 8, 'status' => 0]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHasNoErrors();

        expect((int) $s['item']->fresh()->extra_qty)->toBe(3);
    });

    it('allows a blank received date while on road', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['received_date' => '', 'status' => 0, 'vehicle_number' => 'GJ01AB1234']))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHasNoErrors();

        $receive = RawMaterialReceive::query()->latest('id')->first();
        expect($receive->received_date)->toBeNull()
            ->and($receive->vehicle_number)->toBe('GJ01AB1234')
            ->and((int) $receive->payment_status)->toBe(0);
    });

    it('requires on road date even when status is received', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, [
                'on_road_date' => '',
                'received_date' => now()->toDateString(),
                'status' => 1,
            ]))
            ->assertSessionHasErrors(['on_road_date']);
    });

    it('stores an optional bill number with both dates', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, [
                'bill_no' => 'BILL-15',
                'on_road_date' => '2026-12-01',
                'received_date' => '2026-12-02',
                'status' => 1,
            ]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHasNoErrors();

        $receive = RawMaterialReceive::query()->latest('id')->first();
        expect($receive->bill_no)->toBe('BILL-15')
            ->and($receive->on_road_date->toDateString())->toBe('2026-12-01')
            ->and($receive->received_date->toDateString())->toBe('2026-12-02');
    });

    it('stores an optional transport name typed on the form', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, [
                'transport' => 'Shree Logistics',
                'status' => 0,
            ]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHasNoErrors();

        $receive = RawMaterialReceive::query()->latest('id')->first();
        expect($receive->transport)->toBe('Shree Logistics');
    });

    it('requires received date when status is received', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['received_date' => '', 'status' => 1]))
            ->assertSessionHasErrors(['received_date']);
    });

    it('rejects invalid status', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['status' => 5]))
            ->assertSessionHasErrors(['status']);
    });

    it('rejects negative freight', function () {
        $s = rmrSetup();
        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['freight' => -1]))
            ->assertSessionHasErrors(['freight']);
    });
});

// ─────────────────────────────────────────────

describe('store-persistence', function () {
    it('creates receive entry and redirects with success', function () {
        $s = rmrSetup();

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 3]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_receives', [
            'raw_material_order_id'      => $s['order']->id,
            'raw_material_order_item_id' => $s['item']->id,
            'qty'                        => 3,
        ]);
    });

    it('stores receive with status=0 (on-road) correctly', function () {
        $s = rmrSetup();

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['status' => 0]))
            ->assertRedirect();

        $receive = RawMaterialReceive::latest()->first();
        expect((int) $receive->status)->toBe(0);
    });

    it('derives raw_material_id from the selected order item', function () {
        $s = rmrSetup();

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s))
            ->assertRedirect();

        $receive = RawMaterialReceive::latest()->first();
        expect($receive->raw_material_id)->toBe($s['material']->id);
    });

    it('stores zero freight when field is omitted', function () {
        $s = rmrSetup();
        $payload = rmrPayload($s);
        unset($payload['freight']);

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), $payload)
            ->assertRedirect();

        expect((float) RawMaterialReceive::latest()->value('freight'))->toBe(0.0);
    });

    it('does not reduce pending_qty for on-road store', function () {
        $s = rmrSetup(10);

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 4, 'status' => 0]))
            ->assertRedirect();

        expect($s['item']->fresh()->pending_qty)->toEqual(10);
    });

    it('stores a decimal received qty and reduces pending by that amount', function () {
        $s = rmrSetup(10.5);

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 2.25, 'status' => 1]))
            ->assertRedirect();

        $item = $s['item']->fresh();
        expect(RawMaterialReceive::latest()->first()->qty)->toEqual(2.25)
            ->and($item->received_qty)->toEqual(2.25)
            ->and($item->pending_qty)->toEqual(8.25)
            ->and((float) $s['material']->fresh()->total_stock)->toEqual(2.25);
    });

    it('reduces pending_qty when stored directly as received', function () {
        $s = rmrSetup(10);

        actingAs(rmrActor(['add-raw-material-receive']))
            ->post(route('raw-material.receive.store'), rmrPayload($s, ['qty' => 4, 'status' => 1]))
            ->assertRedirect();

        expect($s['item']->fresh()->pending_qty)->toEqual(6);
    });
});

// ─────────────────────────────────────────────

describe('show', function () {
    it('renders show view with loaded receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['transport' => 'Shree Logistics']);

        actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.show', $receive))
            ->assertOk()
            ->assertViewIs('raw_material_receive.show')
            ->assertViewHas('receive')
            ->assertSee('Transport', false)
            ->assertSee('Shree Logistics', false);
    });

    it('eager loads order, material, and order item on show', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);

        $response = actingAs(rmrActor(['view-raw-material-receive']))
            ->get(route('raw-material.receive.show', $receive));

        $loaded = $response->viewData('receive');
        expect($loaded->relationLoaded('order'))->toBeTrue()
            ->and($loaded->relationLoaded('rawMaterial'))->toBeTrue()
            ->and($loaded->relationLoaded('orderItem'))->toBeTrue();
    });
});

// ─────────────────────────────────────────────

describe('edit', function () {
    it('renders edit view for on-road receive', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0, 'transport' => 'Shree Logistics']);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->get(route('raw-material.receive.edit', $receive))
            ->assertOk()
            ->assertViewIs('raw_material_receive.edit')
            ->assertViewHas('receive')
            ->assertViewHas('receivable_orders')
            ->assertViewHas('supplier_brokers')
            ->assertViewHas('order_items')
            ->assertSee('name="transport"', false)
            ->assertSee('Shree Logistics', false);
    });

    it('renders edit view for a received entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 1]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->get(route('raw-material.receive.edit', $receive))
            ->assertOk()
            ->assertViewIs('raw_material_receive.edit')
            ->assertSee('status_received', false);
    });

    it('redirects to show for cancelled entry (status=2)', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->get(route('raw-material.receive.edit', $receive))
            ->assertRedirect(route('raw-material.receive.show', $receive))
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('update', function () {
    it('updates a received entry and adjusts received qty', function () {
        $s = rmrSetup(10);
        $receive = rmrReceive($s, ['status' => 1, 'qty' => 5]);

        expect((float) $s['item']->fresh()->received_qty)->toEqual(5);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->put(route('raw-material.receive.update', $receive), rmrPayload($s, [
                'qty' => 3,
                'status' => 1,
                'vehicle_number' => 'MH12CD9999',
                'payment_status' => 1,
            ]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('success');

        $receive->refresh();
        expect((float) $receive->qty)->toEqual(3)
            ->and($receive->vehicle_number)->toBe('MH12CD9999')
            ->and((int) $receive->payment_status)->toBe(1)
            ->and((float) $s['item']->fresh()->received_qty)->toEqual(3);
    });

    it('rejects editing cancelled entry (status=2)', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->put(route('raw-material.receive.update', $receive), rmrPayload($s))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('error');
    });

    it('updates on-road receive and redirects', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->put(route('raw-material.receive.update', $receive), rmrPayload($s, ['qty' => 4, 'freight' => 200]))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_receives', ['id' => $receive->id, 'qty' => 4, 'freight' => 200]);
    });
});

// ─────────────────────────────────────────────

describe('markReceived', function () {
    it('marks on-road entry as received', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertRedirect()
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_receives', ['id' => $receive->id, 'status' => 1]);
    });

    it('reduces pending_qty when entry is marked received', function () {
        $s = rmrSetup(10);
        $receive = rmrReceive($s, ['status' => 0, 'qty' => 4]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertRedirect();

        expect($s['item']->fresh()->pending_qty)->toEqual(6);
    });

    it('requires a received date before marking an on-road entry received', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0, 'received_date' => null]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertRedirect()
            ->assertSessionHasErrors(['received_date']);

        expect((int) $receive->fresh()->status)->toBe(0);
    });

    it('asks for on road date when marking received if it was never saved', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0, 'on_road_date' => null, 'received_date' => '2026-12-09']);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertRedirect()
            ->assertSessionHasErrors(['on_road_date']);

        expect((int) $receive->fresh()->status)->toBe(0);
    });

    it('marks an on-road entry received when the date is sent with the action', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0, 'received_date' => null]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive), [
                'received_date' => '2026-12-09',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $receive->fresh();
        expect((int) $fresh->status)->toBe(1)
            ->and($fresh->received_date->toDateString())->toBe('2026-12-09');
    });

    it('blocks marking already-received entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 1]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.markReceived', $receive))
            ->assertRedirect()
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('cancel', function () {
    it('cancels on-road entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.cancel', $receive))
            ->assertRedirect()
            ->assertSessionHas('success');

        assertDatabaseHas('raw_material_receives', ['id' => $receive->id, 'status' => 2]);
    });

    it('blocks cancelling already-received entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 1]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.cancel', $receive))
            ->assertRedirect()
            ->assertSessionHas('error');
    });

    it('blocks cancelling already-cancelled entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);

        actingAs(rmrActor(['edit-raw-material-receive']))
            ->patch(route('raw-material.receive.cancel', $receive))
            ->assertRedirect()
            ->assertSessionHas('error');
    });
});

// ─────────────────────────────────────────────

describe('destroy', function () {
    it('soft-deletes on-road entry and redirects', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);

        actingAs(rmrActor(['delete-raw-material-receive']))
            ->delete(route('raw-material.receive.destroy', $receive))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('success');

        assertSoftDeleted('raw_material_receives', ['id' => $receive->id]);
    });

    it('soft-deletes cancelled entry', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);

        actingAs(rmrActor(['delete-raw-material-receive']))
            ->delete(route('raw-material.receive.destroy', $receive))
            ->assertRedirect()
            ->assertSessionHas('success');

        assertSoftDeleted('raw_material_receives', ['id' => $receive->id]);
    });

    it('soft-deletes a received entry and restores order qty and stock', function () {
        $s = rmrSetup(10);
        $receive = rmrReceive($s, ['status' => 1, 'qty' => 4]);

        expect((float) $s['item']->fresh()->received_qty)->toEqual(4)
            ->and((float) $s['material']->fresh()->total_stock)->toEqual(4);

        actingAs(rmrActor(['delete-raw-material-receive']))
            ->delete(route('raw-material.receive.destroy', $receive))
            ->assertRedirect(route('raw-material.receive.index'))
            ->assertSessionHas('success');

        assertSoftDeleted('raw_material_receives', ['id' => $receive->id]);
        expect((float) $s['item']->fresh()->received_qty)->toEqual(0)
            ->and((float) $s['item']->fresh()->pending_qty)->toEqual(10)
            ->and((float) $s['material']->fresh()->total_stock)->toEqual(0);
    });
});

// ─────────────────────────────────────────────

describe('export', function () {
    it('returns 403 without export-raw-material-receive permission', function () {
        actingAs(rmrActor())
            ->get(route('raw-material.receive.export'))
            ->assertForbidden();
    });

    it('includes bill number and both dates in export headings', function () {
        $receiveHeadings = \App\Support\RawMaterialReceiveExportRows::headings();
        expect($receiveHeadings)
            ->toContain('Order ID', 'Supplier Broker', 'Transport', 'Bill No', 'On Road Date', 'Received Date')
            ->and(array_search('Transport', $receiveHeadings, true))->toBeLessThan(array_search('Vehicle No', $receiveHeadings, true));
        expect((new \App\Exports\Sheets\OrderReceivesSheet(collect()))->headings())
            ->toContain('Transport', 'Bill No', 'On Road Date', 'Received Date');
    });

    it('returns excel download with permission', function () {
        $s = rmrSetup();
        rmrReceive($s);
        actingAs(rmrActor(['export-raw-material-receive']))
            ->get(route('raw-material.receive.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    });

    it('returns pdf list download with permission', function () {
        $s = rmrSetup();
        rmrReceive($s);
        actingAs(rmrActor(['export-raw-material-receive']))
            ->get(route('raw-material.receive.export-list-pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    });
});

// ─────────────────────────────────────────────

describe('model-methods', function () {
    it('isEditable returns true for on-road (status=0)', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);
        expect($receive->isEditable())->toBeTrue();
    });

    it('isEditable returns true for received (status=1)', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 1]);
        expect($receive->isEditable())->toBeTrue();
    });

    it('isEditable returns false for cancelled (status=2)', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);
        expect($receive->isEditable())->toBeFalse();
    });

    it('statusBadge contains On Road for status=0', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 0]);
        expect($receive->statusBadge())->toContain('On Road');
    });

    it('statusBadge contains Received for status=1', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 1]);
        expect($receive->statusBadge())->toContain('Received');
    });

    it('statusBadge contains Cancelled for status=2', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s, ['status' => 2]);
        expect($receive->statusBadge())->toContain('Cancelled');
    });

    it('belongs to order and rawMaterial', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        expect($receive->order->id)->toBe($s['order']->id);
        expect($receive->rawMaterial->id)->toBe($s['material']->id);
    });

    it('belongs to orderItem', function () {
        $s = rmrSetup();
        $receive = rmrReceive($s);
        expect($receive->orderItem->id)->toBe($s['item']->id);
    });
});

// ─────────────────────────────────────────────

/** A second order of the same broker and supplier, for another product. */
function rmrSecond(array $s, float $qty = 5, float $price = 300): array
{
    $material = RawMaterial::create([
        'raw_material_unique_id' => 'RMR-' . uniqid(), 'raw_material_category_id' => $s['category']->id,
        'name' => 'Second-' . uniqid(), 'unit' => 'Ton', 'status' => 1,
    ]);
    $order = RawMaterialOrder::create([
        'order_unique_id' => 'ORDR-' . uniqid(), 'supplier_broker_id' => $s['broker']->id, 'supplier_id' => $s['supplier']->id,
        'order_date' => now()->toDateString(), 'price_basis' => 'FOR + GST', 'status' => 0,
    ]);
    $item = $order->items()->create([
        'raw_material_id' => $material->id, 'total_qty' => $qty, 'price' => $price, 'other_expense' => 0, 'pending_qty' => $qty, 'status' => 0,
    ]);

    return compact('material', 'order', 'item') + $s;
}

function rmrLine(array $s, float $qty, array $extra = []): array
{
    return $extra + ['raw_material_order_id' => $s['order']->id, 'raw_material_order_item_id' => $s['item']->id, 'qty' => $qty, 'freight' => 10];
}

function rmrEntry(array $lines, array $extra = []): array
{
    return $extra + [
        'lines' => $lines, 'vehicle_number' => 'GJ01AB1234', 'bill_no' => 'B-1', 'status' => 0,
        'on_road_date' => now()->toDateString(), 'received_date' => now()->toDateString(),
    ];
}

describe('several products in one entry', function () {
    beforeEach(function () {
        $this->a = rmrSetup(10);
        $this->b = rmrSecond($this->a);
        $this->actor = rmrActor([
            'view-raw-material-receive', 'add-raw-material-receive', 'edit-raw-material-receive',
            'delete-raw-material-receive', 'export-raw-material-receive', 'raw-material-received-onroad',
        ]);
        $this->save = fn (array $lines, array $extra = []) => actingAs($this->actor)->post(route('raw-material.receive.store'), rmrEntry($lines, $extra));
        $this->rows = fn (array $query = []) => actingAs($this->actor)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('raw-material.receive.index', $query))->assertOk();
    });

    it('saves each product on its own order and keeps extra qty there', function () {
        ($this->save)([rmrLine($this->a, 10), rmrLine($this->b, 7, ['freight' => 20])], ['status' => 1])->assertSessionHasNoErrors();

        $lines = RawMaterialReceive::orderBy('id')->get();
        expect($lines)->toHaveCount(2)
            ->and($lines->pluck('receive_group_id')->unique()->all())->toBe([$lines[0]->id])
            ->and($lines->pluck('vehicle_number')->unique()->all())->toBe(['GJ01AB1234'])
            ->and($this->a['order']->fresh()->status)->toEqual(2)
            ->and((float) $this->a['item']->fresh()->extra_qty)->toEqual(0)
            ->and((float) $this->b['item']->fresh()->extra_qty)->toEqual(2)
            ->and((float) $this->a['material']->fresh()->total_stock)->toEqual(10)
            ->and((float) $this->b['material']->fresh()->total_stock)->toEqual(7);
    });

    it('shows one listing row for the entry and one export line for each product', function () {
        ($this->save)([rmrLine($this->a, 4), rmrLine($this->b, 3)]);
        rmrReceive($this->a, ['qty' => 1]);

        $rows = ($this->rows)(['columns' => [['data' => 'id', 'name' => 'id', 'orderable' => 'true']], 'order' => [['column' => 0, 'dir' => 'desc']]]);
        expect($rows->json('recordsFiltered'))->toBe(2)
            ->and($rows->json('data.1.qty'))->toBe(rmQtyFormat(7))
            ->and($rows->json('data.1.material_name'))->toContain($this->a['material']->name)->toContain($this->b['material']->name)
            ->and($rows->json('data.1.products_html'))->toContain($this->b['order']->order_unique_id)
            ->and($rows->json('data.0.products_html'))->toBe('')
            ->and((float) $rows->json('qty_summary.on_road'))->toEqual(8.0);

        // Found by its second product. The card still counts only the matching product.
        $filtered = ($this->rows)(['raw_material_id' => $this->b['material']->id]);
        expect($filtered->json('recordsFiltered'))->toBe(1)
            ->and($filtered->json('data.0.qty'))->toBe(rmQtyFormat(7))
            ->and((float) $filtered->json('qty_summary.on_road'))->toEqual(3.0);

        $built = \App\Support\RawMaterialReceiveExportRows::build(
            \App\Services\RawMaterial\RawMaterialFilterService::receives(new \Illuminate\Http\Request)->get()
        );
        expect(array_column($built['lines'], 0))->toHaveCount(3)
            ->and($built['lines'][1][0])->toBe($built['lines'][2][0])
            ->and($built['lines'][0][0])->not->toBe($built['lines'][1][0])
            ->and($built['summary'])->toContain(['Entries', 2], ['Product lines', 3]);
        actingAs($this->actor)->get(route('raw-material.receive.export-list-pdf'))->assertOk();
        actingAs($this->actor)->get(route('raw-material.receive.export'))->assertOk();

        $dashboard = actingAs($this->actor)->getJson(route('dashboard.data.raw-material-receives'))->assertOk();
        expect($dashboard->json('data'))->toHaveCount(2);
    });

    it('blocks a repeated item, another supplier and a wrong order without saving anything', function () {
        $other = rmrSetup();
        $mismatch = ['raw_material_order_id' => $this->a['order']->id] + rmrLine($this->b, 1);

        ($this->save)([rmrLine($this->a, 1), rmrLine($this->a, 2)])->assertSessionHasErrors('lines.1.raw_material_order_id');
        ($this->save)([rmrLine($this->a, 1), rmrLine($other, 2)])->assertSessionHasErrors('lines.1.raw_material_order_id');
        ($this->save)([$mismatch])->assertSessionHasErrors('lines.0.raw_material_order_id');
        ($this->save)([rmrLine($this->a, 1), rmrLine($this->b, 0)])->assertSessionHasErrors('lines.1.qty');
        ($this->save)([])->assertSessionHasErrors('lines');
        expect(RawMaterialReceive::count())->toBe(0);
    });

    it('changes, removes and adds products when the entry is edited', function () {
        $c = rmrSecond($this->a, 8);
        ($this->save)([rmrLine($this->a, 4), rmrLine($this->b, 3)], ['status' => 1]);
        [$first, $second] = RawMaterialReceive::orderBy('id')->get()->all();

        $page = actingAs($this->actor)->get(route('raw-material.receive.edit', $second))->assertOk();
        expect($page->viewData('form_lines'))->toHaveCount(2);

        // Drop the first product, change the second, add a third.
        actingAs($this->actor)->put(route('raw-material.receive.update', $second), rmrEntry(
            [rmrLine($this->b, 5, ['id' => $second->id]), rmrLine($c, 2)],
            ['status' => 1, 'removed_lines' => [$first->id], 'vehicle_number' => 'NEW-1']
        ))->assertSessionHasNoErrors();

        $lines = RawMaterialReceive::orderBy('id')->get();
        expect($lines->pluck('raw_material_order_item_id')->all())->toBe([$this->b['item']->id, $c['item']->id])
            ->and($lines->pluck('receive_group_id')->unique()->all())->toBe([$first->id])
            ->and($lines->pluck('vehicle_number')->unique()->all())->toBe(['NEW-1'])
            ->and((float) $this->a['material']->fresh()->total_stock)->toEqual(0)
            ->and((float) $this->a['item']->fresh()->pending_qty)->toEqual(10)
            ->and((float) $this->b['material']->fresh()->total_stock)->toEqual(5)
            ->and((float) $c['material']->fresh()->total_stock)->toEqual(2)
            ->and(($this->rows)()->json('recordsFiltered'))->toBe(1);

        // A product of another entry cannot be pulled in.
        $foreign = rmrReceive($this->a);
        actingAs($this->actor)->put(route('raw-material.receive.update', $second), rmrEntry([rmrLine($this->a, 1, ['id' => $foreign->id])]))
            ->assertSessionHasErrors('lines.0.raw_material_order_id');
    });

    it('marks received, cancels and deletes the whole entry', function () {
        ($this->save)([rmrLine($this->a, 4), rmrLine($this->b, 3)], ['received_date' => null]);
        $second = RawMaterialReceive::orderByDesc('id')->first();
        actingAs($this->actor)->get(route('raw-material.receive.show', $second))->assertOk()
            ->assertSee($this->a['material']->name)->assertSee($this->b['material']->name)->assertSee($second->entryNumber());

        actingAs($this->actor)->patch(route('raw-material.receive.markReceived', $second), ['received_date' => now()->toDateString()]);
        expect(RawMaterialReceive::pluck('status')->unique()->all())->toEqual([1])
            ->and((float) $this->a['material']->fresh()->total_stock)->toEqual(4)
            ->and((float) $this->b['material']->fresh()->total_stock)->toEqual(3);

        actingAs($this->actor)->delete(route('raw-material.receive.destroy', $second));
        expect(RawMaterialReceive::count())->toBe(0)
            ->and((float) $this->a['material']->fresh()->total_stock)->toEqual(0)
            ->and((float) $this->b['item']->fresh()->pending_qty)->toEqual(5);

        ($this->save)([rmrLine($this->a, 4), rmrLine($this->b, 3)]);
        actingAs($this->actor)->patch(route('raw-material.receive.cancel', RawMaterialReceive::first()));
        expect(RawMaterialReceive::pluck('status')->unique()->all())->toEqual([2]);
    });
});
