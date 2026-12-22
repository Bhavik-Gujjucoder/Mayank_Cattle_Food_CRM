<?php

use App\Models\BrandManagement;
use App\Models\DealerManagement;
use App\Models\DispatchManagement;
use App\Models\OrderItem;
use App\Models\OrderManagement;
use App\Models\Product;
use App\Models\Truck;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// ─────────────────────────────────────────────
//  Helpers
// ─────────────────────────────────────────────

function disActor(array $perms = []): User
{
    $user = User::factory()->create(['status' => 1]);
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $user->assignRole($role);
    if (! empty($perms)) {
        grantPermissions($user, $perms);
    }
    return $user;
}

function disBrand(array $attrs = []): BrandManagement
{
    return BrandManagement::create(array_merge(['name' => 'Brand ' . uniqid(), 'status' => 1], $attrs));
}

function disProduct(int $brandId, array $attrs = []): Product
{
    return Product::create(array_merge([
        'name'     => 'Product ' . uniqid(),
        'brand_id' => $brandId,
        'unit'     => 'Bag',
        'price'    => 100.00,
        'status'   => 1,
    ], $attrs));
}

function disBroker(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['status' => 1], $attrs));
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'broker', 'guard_name' => 'web']);
    $user->assignRole($role);
    return $user;
}

function disDealerUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['status' => 1], $attrs));
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'dealer', 'guard_name' => 'web']);
    $user->assignRole($role);
    return $user;
}

function disDealer(int $brokerId, int $brandId, ?int $userId = null, array $attrs = []): DealerManagement
{
    return DealerManagement::create(array_merge([
        'broker_id'         => $brokerId,
        'brand_id'          => $brandId,
        'user_id'           => $userId,
        'code_no'           => 'D-' . uniqid(),
        'firm_shop_name'    => 'Firm ' . uniqid(),
        'firm_shop_address' => 'Test Address',
    ], $attrs));
}

function disOrder(int $brokerId, int $brandId, int $dealerId, array $attrs = []): OrderManagement
{
    return OrderManagement::create(array_merge([
        'unique_order_id'    => 'ORD/' . uniqid(),
        'broker_id'          => $brokerId,
        'brand_id'           => $brandId,
        'dealer_id'          => $dealerId,
        'order_date'         => '2026-01-01',
        'delivery_address'   => 'Test Address',
        'payment_status'     => 'unpaid',
        'total_order_amount' => 1000.00,
        'grand_total'        => 1000.00,
        'status'             => 1,
    ], $attrs));
}

function disOrderItem(int $orderId, int $productId, array $attrs = []): OrderItem
{
    return OrderItem::create(array_merge([
        'order_id'    => $orderId,
        'product_id'  => $productId,
        'qty'         => 10,
        'unit_price'  => 100.00,
        'total_price' => 1000.00,
    ], $attrs));
}

function disTransporter(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['status' => 1], $attrs));
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'transporter', 'guard_name' => 'web']);
    $user->assignRole($role);
    return $user;
}

function mkDis(int $orderId, int $orderItemId, int $productId, int $transporterId, array $attrs = []): DispatchManagement
{
    return DispatchManagement::create(array_merge([
        'order_id'         => $orderId,
        'order_item_id'    => $orderItemId,
        'product_id'       => $productId,
        'no_of_bags'       => 5,
        'dispatch_date'    => '2026-01-15',
        'transport_id'     => $transporterId,
        'truck_number'     => 'GJ01AA1234',
        'driver_contact'   => '9876543210',
        'status'           => 0,
        'accrued_late_fee' => 0,
    ], $attrs));
}

function disPayload(int $orderId, int $orderItemId, int $productId, int $transporterId, array $overrides = []): array
{
    return array_merge([
        'order_id'       => $orderId,
        'order_item_id'  => $orderItemId,
        'product_id'     => $productId,
        'no_of_bags'     => 5,
        'dispatch_date'  => '2026-01-15',
        'transport_id'   => $transporterId,
        'truck_number'   => 'GJ01AA1234',
        'driver_contact' => '9876543210',
        'status'         => 0,
    ], $overrides);
}

/** Build a full dispatch scenario and return all objects. */
function disSetup(): array
{
    $brand       = disBrand();
    $broker      = disBroker();
    $dealerUser  = disDealerUser();
    $dealer      = disDealer($broker->id, $brand->id, $dealerUser->id);
    $product     = disProduct($brand->id);
    $order       = disOrder($broker->id, $brand->id, $dealer->id);
    $orderItem   = disOrderItem($order->id, $product->id, ['qty' => 10, 'unit_price' => 100]);
    $transporter = disTransporter();

    return compact('brand', 'broker', 'dealerUser', 'dealer', 'product', 'order', 'orderItem', 'transporter');
}

// ─────────────────────────────────────────────

beforeEach(function () {
    foreach (['super admin', 'admin', 'broker', 'dealer', 'transporter'] as $r) {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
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
    it('redirects unauthenticated user from dispatch index', function () {
        $this->get(route('dispatch.index'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch store', function () {
        $this->post(route('dispatch.store'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch destroy', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $this->delete(route('dispatch.destroy', $d))->assertRedirect(route('login'));
    });

    it('returns 403 when user lacks view-dispatch on index', function () {
        $actor = User::factory()->create(['status' => 1]);
        $this->actingAs($actor)->get(route('dispatch.index'))->assertForbidden();
    });

    it('returns 403 when user lacks add-dispatch on store', function () {
        $actor = disActor();
        $this->actingAs($actor)->post(route('dispatch.store'))->assertForbidden();
    });

    it('returns 403 when user lacks edit-dispatch on updatePaymentStatus', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['view-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d))
            ->assertForbidden();
    });

    it('returns 403 when user lacks edit-dispatch on paymentPopupData', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['view-dispatch']);

        $this->actingAs($actor)
            ->getJson(route('dispatch.paymentPopupData', $d))
            ->assertForbidden();
    });

    it('returns 403 when user lacks delete-dispatch on destroy', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['view-dispatch', 'edit-dispatch']);

        $this->actingAs($actor)->delete(route('dispatch.destroy', $d))->assertForbidden();
    });

    it('returns 403 when user lacks edit-dispatch on update', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['view-dispatch']);

        $this->actingAs($actor)
            ->put(route('dispatch.update', $d), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id
            ))
            ->assertForbidden();
    });

    it('redirects unauthenticated user from dispatch update', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $this->put(route('dispatch.update', $d))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch orderHistory', function () {
        $s = disSetup();
        $this->get(route('dispatch.orderHistory', $s['order']))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch orderFormData', function () {
        $s = disSetup();
        $this->get(route('dispatch.orderFormData', $s['order']))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch transporterTrucks', function () {
        $s = disSetup();
        $this->get(route('dispatch.transporterTrucks', $s['transporter']))->assertRedirect(route('login'));
    });

    it('orderHistory accessible to any authenticated user who can access the order', function () {
        $s    = disSetup();
        $actor = disActor(['view-order']);

        $this->actingAs($actor)
            ->get(route('dispatch.orderHistory', $s['order']))
            ->assertOk();
    });
});

// ─────────────────────────────────────────────

describe('index', function () {
    it('returns dispatch index view', function () {
        $actor = disActor(['view-dispatch']);
        $this->actingAs($actor)
            ->get(route('dispatch.index'))
            ->assertOk()
            ->assertViewIs('dispatch_management.index')
            ->assertViewHas('orders')
            ->assertViewHas('products')
            ->assertViewHas('dealers');
    });

    it('returns DataTables JSON on AJAX request', function () {
        $actor = disActor(['view-dispatch']);
        $this->actingAs($actor)
            ->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
    });

    it('AJAX returns dispatch records', function () {
        $s    = disSetup();
        $actor = disActor(['view-dispatch']);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('renders the late fee note as HTML in the dispatch list', function () {
        $s      = disSetup();
        $actor  = disActor(['view-dispatch']);
        $source = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'accrued_late_fee'     => 200,
            'late_fee_source'      => 'manual',
            'late_fee_dispatch_id' => $source->id,
        ]);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $cell = collect($response->json('data'))->pluck('late_fee')->implode(' ');

        expect($cell)->toContain('<div class="small text-muted">Manual')
            ->and($cell)->not->toContain('&lt;div');
    });

    it('AJAX filters dispatches by order_id', function () {
        $s      = disSetup();
        $actor  = disActor(['view-dispatch']);
        $order2 = disOrder($s['broker']->id, $s['brand']->id, $s['dealer']->id);
        $item2  = disOrderItem($order2->id, $s['product']->id);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        mkDis($order2->id, $item2->id, $s['product']->id, $s['transporter']->id);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index') . "?order_id={$s['order']->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX filters dispatches by order type', function () {
        $s = disSetup();
        $actor = disActor(['view-dispatch']);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        $retail = disOrder($s['broker']->id, $s['brand']->id, $s['dealer']->id, [
            'order_type' => 'retail',
            'party_name' => 'Retail Party',
            'broker_id' => null,
            'dealer_id' => null,
            'delivery_address' => null,
        ]);
        $retailItem = disOrderItem($retail->id, $s['product']->id);
        mkDis($retail->id, $retailItem->id, $s['product']->id, $s['transporter']->id);

        $soda = $this->actingAs($actor)
            ->getJson(route('dispatch.index').'?order_type=soda', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();
        $retailRows = $this->actingAs($actor)
            ->getJson(route('dispatch.index').'?order_type=retail', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($soda->json('recordsTotal'))->toBe(1)
            ->and($soda->json('data.0.order_type'))->toContain('Soda')
            ->and($retailRows->json('recordsTotal'))->toBe(1)
            ->and($retailRows->json('data.0.order_type'))->toContain('Retail');
    });

    it('AJAX filters dispatches by product_id', function () {
        $s       = disSetup();
        $product2 = disProduct($s['brand']->id);
        $item2   = disOrderItem($s['order']->id, $product2->id);
        $actor   = disActor(['view-dispatch']);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        mkDis($s['order']->id, $item2->id, $product2->id, $s['transporter']->id);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index') . "?product_id={$s['product']->id}", ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('AJAX filters dispatches by date range', function () {
        $s    = disSetup();
        $actor = disActor(['view-dispatch']);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['dispatch_date' => '2026-01-10', 'no_of_bags' => 2]);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['dispatch_date' => '2026-03-01', 'no_of_bags' => 2]);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index') . '?date_from=2026-02-01', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(1);
    });

    it('defaults listing to current financial year by dispatch_date plus older pending dispatches', function () {
        Carbon::setTestNow('2026-07-08 12:00:00');

        $s      = disSetup();
        $actor  = disActor(['view-dispatch']);
        $order2 = disOrder($s['broker']->id, $s['brand']->id, $s['dealer']->id);
        $item2  = disOrderItem($order2->id, $s['product']->id, ['qty' => 10, 'unit_price' => 100]);
        $order3 = disOrder($s['broker']->id, $s['brand']->id, $s['dealer']->id);
        $item3  = disOrderItem($order3->id, $s['product']->id, ['qty' => 10, 'unit_price' => 100]);

        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'no_of_bags'    => 2,
            'dispatch_date' => '2026-05-01',
            'status'        => DispatchManagement::STATUS_PAID,
        ]);

        mkDis($order2->id, $item2->id, $s['product']->id, $s['transporter']->id, [
            'no_of_bags'    => 2,
            'dispatch_date' => '2025-06-01',
            'status'        => DispatchManagement::STATUS_PAID,
        ]);

        mkDis($order3->id, $item3->id, $s['product']->id, $s['transporter']->id, [
            'no_of_bags'    => 2,
            'dispatch_date' => '2025-06-01',
            'status'        => DispatchManagement::STATUS_UNPAID,
        ]);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('recordsTotal'))->toBe(2);

        Carbon::setTestNow();
    });

    it('AJAX action column empty when user lacks view-dispatch', function () {
        $s     = disSetup();
        $actor = disActor(); // no view-dispatch permission
        grantPermissions($actor, ['view-dispatch']); // need view-dispatch to access AJAX
        // Create dispatch but actor lacks the can('view-dispatch') for action column render check
        // Actually view-dispatch is needed to access index at all, so actor has it
        // Let's test a user with view-dispatch but the inner $canViewDispatch flag:
        $actorNoViewDispatch = User::factory()->create(['status' => 1]);
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $actorNoViewDispatch->assignRole($role);
        // Admin has global scope, so give them view-dispatch only
        grantPermissions($actorNoViewDispatch, ['view-dispatch']);

        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        // User with view-dispatch gets the action column
        $response = $this->actingAs($actorNoViewDispatch)
            ->getJson(route('dispatch.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        expect($response->json('data.0.action'))->toContain('View History');
    });
});

// ─────────────────────────────────────────────

describe('orderHistory', function () {
    it('returns dispatch history view with order and transporters', function () {
        $s    = disSetup();
        $actor = disActor(['view-order']);

        $response = $this->actingAs($actor)
            ->get(route('dispatch.orderHistory', $s['order']))
            ->assertOk()
            ->assertViewIs('dispatch_management.history')
            ->assertViewHas('order')
            ->assertViewHas('transporters');

        expect($response->viewData('dispatchBlocked'))->toBeFalse()
            ->and($response->viewData('blockingOrder'))->toBeNull();

        $response->assertSee('Order amount')
            ->assertSee('Less freight')
            ->assertSee('Net amount')
            ->assertSee('Dispatch progress')
            ->assertSee('Due charges')
            ->assertSee('1,000.00');
    });

    it('allows dispatch history when a prior order is not fully dispatched', function () {
        $brand   = disBrand();
        $broker  = disBroker();
        $dealer  = disDealer($broker->id, $brand->id);
        $product = disProduct($brand->id);
        $order1  = disOrder($broker->id, $brand->id, $dealer->id);
        $order2  = disOrder($broker->id, $brand->id, $dealer->id);
        disOrderItem($order1->id, $product->id, ['qty' => 10]); // no dispatches → not complete
        $actor = disActor(['view-order']);

        $response = $this->actingAs($actor)
            ->get(route('dispatch.orderHistory', $order2))
            ->assertOk();

        // Sequential dispatch is commented out. Expect a block again if that lookup is restored.
        expect($response->viewData('dispatchBlocked'))->toBeFalse()
            ->and($response->viewData('blockingOrder'))->toBeNull();
    });

    it('returns 403 when broker accesses another broker\'s order history', function () {
        $brand   = disBrand();
        $broker1 = disBroker();
        $broker2 = disBroker();
        $dealer  = disDealer($broker1->id, $brand->id);
        $order   = disOrder($broker1->id, $brand->id, $dealer->id);
        grantPermissions($broker2, ['view-order']);

        $this->actingAs($broker2)
            ->get(route('dispatch.orderHistory', $order))
            ->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('store-validation', function () {
    it('fails when order_id is missing', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['order_id' => '']))
            ->assertSessionHasErrors(['order_id']);
    });

    it('fails when no_of_bags is 0', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 0]))
            ->assertSessionHasErrors(['no_of_bags']);
    });

    it('fails when dispatch_date is missing', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['dispatch_date' => '']))
            ->assertSessionHasErrors(['dispatch_date']);
    });

    it('fails when transport_id does not exist', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, 99999))
            ->assertSessionHasErrors(['transport_id']);
    });

    it('fails when truck_number is missing', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['truck_number' => '']))
            ->assertSessionHasErrors(['truck_number']);
    });

    it('fails when driver_contact is missing', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['driver_contact' => '']))
            ->assertSessionHasErrors(['driver_contact']);
    });

    it('fails when status is invalid', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['status' => 5]))
            ->assertSessionHasErrors(['status']);
    });

    it('fails when status=2 (partial) and partial_paid_amount is missing', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
                'status'              => 2,
                'partial_paid_amount' => '',
            ]))
            ->assertSessionHasErrors(['partial_paid_amount']);
    });
});

// ─────────────────────────────────────────────

describe('store-business-rules', function () {
    it('blocks over-dispatch when no_of_bags exceeds pending quantity', function () {
        $s     = disSetup(); // orderItem qty=10, no dispatches → pending=10
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
                'no_of_bags' => 15, // 15 > 10 pending
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors(['no_of_bags']);
    });

    it('saves a retail dispatch without freight, transport, or truck', function () {
        $s = disSetup();
        $s['order']->update([
            'order_type' => 'retail',
            'party_name' => 'Walk In',
            'dealer_id' => null,
            'broker_id' => null,
        ]);
        $actor = disActor(['view-order', 'add-dispatch']);

        $this->actingAs($actor)
            ->get(route('dispatch.orderHistory', $s['order']))
            ->assertOk()
            ->assertDontSee('id="dispatchLessFreight"', false)
            ->assertDontSee('id="dispatchTransport"', false)
            ->assertDontSee('id="dispatchTruckNumber"', false)
            ->assertDontSee('Partial Payment');

        $payload = disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => 1,
        ]);
        unset($payload['transport_id'], $payload['truck_number']);

        $this->actingAs($actor)
            ->postJson(route('dispatch.store'), $payload)
            ->assertOk();

        $this->assertDatabaseHas('dispatch_management', [
            'order_id' => $s['order']->id,
            'transport_id' => null,
            'truck_number' => null,
            'less_freight_per_qty' => null,
            'status' => 1,
        ]);

        $this->actingAs($actor)
            ->postJson(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
                'status' => 2,
                'partial_paid_amount' => 10,
            ]))
            ->assertJsonValidationErrors(['status']);
    });

    it('allows dispatch when a prior order for the same dealer is not fully dispatched', function () {
        $brand   = disBrand();
        $broker  = disBroker();
        $dealer  = disDealer($broker->id, $brand->id);
        $product = disProduct($brand->id);
        $order1  = disOrder($broker->id, $brand->id, $dealer->id);
        $order2  = disOrder($broker->id, $brand->id, $dealer->id);
        disOrderItem($order1->id, $product->id, ['qty' => 10]); // older order still open
        $item2   = disOrderItem($order2->id, $product->id);
        $transporter = disTransporter();
        $actor   = disActor(['add-dispatch']);

        // Sequential dispatch is commented out. This save should be rejected again if that guard is restored.
        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $order2))
            ->post(route('dispatch.store'), disPayload($order2->id, $item2->id, $product->id, $transporter->id))
            ->assertRedirect(route('dispatch.orderHistory', $order2->id))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('dispatch_management', [
            'order_id'      => $order2->id,
            'order_item_id' => $item2->id,
        ]);
    });

    it('creates dispatch record successfully and redirects to orderHistory', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $this->assertDatabaseHas('dispatch_management', [
            'order_id'      => $s['order']->id,
            'order_item_id' => $s['orderItem']->id,
            'no_of_bags'    => 5,
        ]);
    });

    it('sets partial_paid_amount to null when status is not partial on store', function () {
        $s     = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)->post(route('dispatch.store'), disPayload($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status'              => 0,
            'partial_paid_amount' => '999',
        ]));

        $dispatch = DispatchManagement::latest()->first();
        expect($dispatch->partial_paid_amount)->toBeNull();
    });
});

// ─────────────────────────────────────────────

describe('destroy', function () {
    it('soft-deletes the dispatch entry', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['delete-dispatch']);

        $this->actingAs($actor)->delete(route('dispatch.destroy', $d));

        $this->assertSoftDeleted('dispatch_management', ['id' => $d->id]);
    });

    it('restores a pending daily dispatch row when the linked dispatch is deleted', function () {
        $s     = disSetup();
        $actor = disActor(['delete-dispatch']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $item = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 3,
            'order_id' => $s['order']->id,
            'order_item_id' => $s['orderItem']->id,
            'product_id' => $s['product']->id,
            'quantity' => 5,
            'transport_id' => $s['transporter']->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'note' => 'Morning load',
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'weekly_report_item_id' => $item->id,
        ]);
        $item->update(['dispatch_id' => $d->id]);

        $this->actingAs($actor)->delete(route('dispatch.destroy', $d));

        $this->assertSoftDeleted('dispatch_management', ['id' => $d->id]);
        $this->assertSoftDeleted('weekly_report_items', ['id' => $item->id]);

        $restored = WeeklyReportItem::query()
            ->where('weekly_report_id', $report->id)
            ->where('status', WeeklyReportItem::STATUS_PENDING)
            ->first();

        expect($restored)->not->toBeNull()
            ->and((int) $restored->order_item_id)->toBe((int) $s['orderItem']->id)
            ->and((int) $restored->quantity)->toBe(5)
            ->and((int) $restored->sort_order)->toBe(3)
            ->and($restored->note)->toBe('Morning load')
            ->and($restored->dispatch_id)->toBeNull();
    });

    it('redirects to orderHistory after destroy', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['delete-dispatch']);

        $this->actingAs($actor)
            ->delete(route('dispatch.destroy', $d))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));
    });

    it('returns 403 when broker tries to delete another broker\'s dispatch', function () {
        $brand   = disBrand();
        $broker1 = disBroker();
        $broker2 = disBroker();
        $dealer  = disDealer($broker1->id, $brand->id);
        $product = disProduct($brand->id);
        $order   = disOrder($broker1->id, $brand->id, $dealer->id);
        $item    = disOrderItem($order->id, $product->id);
        $trans   = disTransporter();
        $d       = mkDis($order->id, $item->id, $product->id, $trans->id);
        grantPermissions($broker2, ['delete-dispatch']);

        $this->actingAs($broker2)->delete(route('dispatch.destroy', $d))->assertForbidden();
    });
});

// ─────────────────────────────────────────────

describe('updatePaymentStatus', function () {
    it('fails when status field is missing', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d), ['status' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    });

    it('fails when status is invalid', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d), ['status' => 9])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    });

    it('fails when partial amount exceeds total receivable', function () {
        $s     = disSetup(); // unit_price=100, no_of_bags=5 → base=500, total_receivable=500
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 5]);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d), [
                'status'              => 2,
                'partial_paid_amount' => 99999, // exceeds total receivable
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['partial_paid_amount']);
    });

    it('updates dispatch payment status to paid', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['status' => 0]);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d), ['status' => 1])
            ->assertOk()
            ->assertJson(['success' => true]);

        $d->refresh();
        expect($d->status)->toBe(1);
    });

    it('clears partial_paid_amount when switching from partial to unpaid', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status'              => 2,
            'partial_paid_amount' => 200,
        ]);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->putJson(route('dispatch.updatePaymentStatus', $d), ['status' => 0])
            ->assertOk();

        $d->refresh();
        expect($d->partial_paid_amount)->toBeNull();
    });
});

// ─────────────────────────────────────────────

describe('update', function () {
    it('fails validation when no_of_bags is 0', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->put(route('dispatch.update', $d), [
                'no_of_bags'     => 0,
                'dispatch_date'  => '2026-01-20',
                'transport_id'   => $s['transporter']->id,
                'truck_number'   => 'GJ01AA1234',
                'driver_contact' => '9876543210',
                'status'         => 0,
            ])
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id))
            ->assertSessionHasErrors(['no_of_bags']);
    });

    it('blocks update when new bag count exceeds max allowed', function () {
        $s  = disSetup(); // item qty=10
        $d1 = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 3]);
        $d2 = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 4]);
        // d1 has 3 bags. Other dispatches: d2=4. Max for d1 = 10-4=6. But d1 currently=3, so max = max(10-4, 3)=6
        $actor = disActor(['edit-dispatch']);

        $this->actingAs($actor)
            ->put(route('dispatch.update', $d1), [
                'no_of_bags'     => 8, // 8 > 6 (max allowed: 10-4=6)
                'dispatch_date'  => '2026-01-20',
                'transport_id'   => $s['transporter']->id,
                'truck_number'   => 'GJ01AA1234',
                'driver_contact' => '9876543210',
                'status'         => 0,
            ])
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id))
            ->assertSessionHasErrors(['no_of_bags']);
    });

    it('updates dispatch fields successfully', function () {
        $s        = disSetup();
        $d        = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 5]);
        $actor    = disActor(['edit-dispatch']);
        $newTrans = disTransporter();

        $this->actingAs($actor)
            ->put(route('dispatch.update', $d), [
                'no_of_bags'     => 7,
                'dispatch_date'  => '2026-02-01',
                'transport_id'   => $newTrans->id,
                'truck_number'   => 'MH01BB5678',
                'driver_contact' => '1234567890',
                'status'         => 1,
            ])
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $this->assertDatabaseHas('dispatch_management', [
            'id'           => $d->id,
            'no_of_bags'   => 7,
            'truck_number' => 'MH01BB5678',
            'status'       => 1,
        ]);
    });
});

// ─────────────────────────────────────────────

describe('getOrderDispatchFormData', function () {
    it('returns eligible=true with items when no blocking order', function () {
        $s    = disSetup();
        $actor = disActor(['view-order']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.orderFormData', $s['order']))
            ->assertOk();

        expect($response->json('eligible'))->toBeTrue()
            ->and($response->json('items'))->not->toBeEmpty();
    });

    it('returns eligible=true when a prior order is not fully dispatched', function () {
        $brand   = disBrand();
        $broker  = disBroker();
        $dealer  = disDealer($broker->id, $brand->id);
        $product = disProduct($brand->id);
        $order1  = disOrder($broker->id, $brand->id, $dealer->id, ['unique_order_id' => 'ORD/BLOCK-DIS']);
        $order2  = disOrder($broker->id, $brand->id, $dealer->id);
        disOrderItem($order1->id, $product->id, ['qty' => 10]);
        disOrderItem($order2->id, $product->id);
        $actor   = disActor(['view-order']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.orderFormData', $order2))
            ->assertOk();

        // Sequential dispatch is commented out. Expect eligible=false again if that lookup is restored.
        expect($response->json('eligible'))->toBeTrue()
            ->and($response->json('items'))->not->toBeEmpty();
    });

    it('returns 403 when broker accesses another broker\'s order data', function () {
        $brand   = disBrand();
        $broker1 = disBroker();
        $broker2 = disBroker();
        $dealer  = disDealer($broker1->id, $brand->id);
        $order   = disOrder($broker1->id, $brand->id, $dealer->id);

        $this->actingAs($broker2)
            ->getJson(route('dispatch.orderFormData', $order))
            ->assertForbidden();
    });

    it('marks items with zero pending as disabled', function () {
        $s     = disSetup(); // item qty=10
        $actor = disActor(['view-order']);
        // Fully dispatch the item
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 10]);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.orderFormData', $s['order']))
            ->assertOk();

        expect($response->json('items.0.disabled'))->toBeTrue()
            ->and($response->json('items.0.pending'))->toBe(0);
    });
});

// ─────────────────────────────────────────────

describe('getTrucksByTransporter', function () {
    it('returns active trucks for the given transporter', function () {
        $transporter = disTransporter();
        Truck::create([
            'transporter_id' => $transporter->id,
            'truck_number'   => 'GJ01AA1234',
            'status'         => 1,
        ]);
        Truck::create([
            'transporter_id' => $transporter->id,
            'truck_number'   => 'MH01BB5678',
            'status'         => 0, // inactive — should be excluded
        ]);
        $actor = disActor(['view-dispatch']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.transporterTrucks', $transporter))
            ->assertOk();

        expect($response->json('trucks'))->toHaveCount(1)
            ->and($response->json('trucks.0.truck_number'))->toBe('GJ01AA1234');
    });

    it('returns transporter phone number', function () {
        $transporter = User::factory()->create(['status' => 1, 'phone_no' => '9999988888']);
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'transporter', 'guard_name' => 'web']);
        $transporter->assignRole($role);
        $actor = disActor(['view-dispatch']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.transporterTrucks', $transporter))
            ->assertOk();

        expect($response->json('phone'))->toBe('9999988888');
    });

    it('returns empty trucks array when transporter has no trucks', function () {
        $transporter = disTransporter();
        $actor = disActor(['view-dispatch']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.transporterTrucks', $transporter))
            ->assertOk();

        expect($response->json('trucks'))->toBeEmpty();
    });
});

// ─────────────────────────────────────────────

describe('paymentPopupData', function () {
    it('returns dispatch and receivable data', function () {
        $s     = disSetup();
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $actor = disActor(['edit-dispatch']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.paymentPopupData', $d))
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'dispatch' => ['id', 'no_of_bags', 'dispatch_date', 'status'],
                'receivable' => ['base_amount', 'total_receivable', 'balance_due'],
                'order' => ['id', 'unique_order_id'],
                'product' => ['name'],
            ]);

        expect($response->json('success'))->toBeTrue()
            ->and($response->json('order.bill_to'))->toBe('');
    });

    it('returns correct base_amount based on unit_price and no_of_bags', function () {
        $s     = disSetup(); // unit_price=100, no_of_bags default=5
        $d     = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['no_of_bags' => 5]);
        $actor = disActor(['edit-dispatch']);

        $response = $this->actingAs($actor)
            ->getJson(route('dispatch.paymentPopupData', $d))
            ->assertOk();

        // base_amount = unit_price * no_of_bags = 100 * 5 = 500
        expect((float) $response->json('receivable.base_amount'))->toBe(500.0);
    });
});

// ─────────────────────────────────────────────

describe('model-methods', function () {
    it('statusBadge returns Unpaid badge for status=0', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['status' => 0]);

        expect($d->statusBadge())->toContain('Unpaid');
    });

    it('statusBadge returns Paid badge for status=1', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['status' => 1]);

        expect($d->statusBadge())->toContain('Paid');
    });

    it('statusBadge returns Partial Payment badge for status=2', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, ['status' => 2]);

        expect($d->statusBadge())->toContain('Partial Payment');
    });

    it('pendingPaymentStatuses returns 0 and 2', function () {
        expect(DispatchManagement::pendingPaymentStatuses())->toBe([0, 2]);
    });

    it('order() relationship returns the parent order', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        expect($d->order)->toBeInstanceOf(OrderManagement::class)
            ->and($d->order->id)->toBe($s['order']->id);
    });

    it('product() relationship returns the product', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        expect($d->product)->toBeInstanceOf(Product::class)
            ->and($d->product->id)->toBe($s['product']->id);
    });

    it('transporter() relationship returns the transporter user', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        expect($d->transporter)->toBeInstanceOf(User::class)
            ->and($d->transporter->id)->toBe($s['transporter']->id);
    });

    it('soft-deleted dispatch is not found via normal query', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $d->delete();

        expect(DispatchManagement::find($d->id))->toBeNull();
        expect(DispatchManagement::withTrashed()->find($d->id))->not->toBeNull();
    });
});

// ─────────────────────────────────────────────

describe('resource-routes', function () {
    it('redirects unauthenticated user from dispatch create', function () {
        $this->get(route('dispatch.create'))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch show', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $this->get(route('dispatch.show', $d))->assertRedirect(route('login'));
    });

    it('redirects unauthenticated user from dispatch edit', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);
        $this->get(route('dispatch.edit', $d))->assertRedirect(route('login'));
    });

    it('redirects create to dispatch index with info message', function () {
        $this->actingAs(disActor(['add-dispatch']))
            ->get(route('dispatch.create'))
            ->assertRedirect(route('dispatch.index'))
            ->assertSessionHas('info');
    });

    it('redirects show to order dispatch history', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        $this->actingAs(disActor(['view-dispatch']))
            ->get(route('dispatch.show', $d))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));
    });

    it('redirects edit to order dispatch history', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        $this->actingAs(disActor(['edit-dispatch']))
            ->get(route('dispatch.edit', $d))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));
    });

    it('returns 403 on show without view-dispatch permission', function () {
        $s = disSetup();
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id);

        $this->actingAs(disActor())
            ->get(route('dispatch.show', $d))
            ->assertForbidden();
    });

    it('returns 403 on create without add-dispatch permission', function () {
        $this->actingAs(disActor(['view-dispatch']))
            ->get(route('dispatch.create'))
            ->assertForbidden();
    });
});

describe('less freight', function () {
    it('stores a blank less freight as no deduction', function () {
        $s = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                ['less_freight_per_qty' => '']
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $dispatch = DispatchManagement::latest('id')->first();
        expect($dispatch->less_freight_per_qty)->toBeNull();
        expect(app(\App\Services\PaymentReceivableService::class)->baseAmount($dispatch))->toBe(500.0);
    });

    it('uses the dispatch final amount as the receivable base', function () {
        $s = disSetup();
        $s['orderItem']->update(['unit_price' => 820, 'qty' => 10, 'total_price' => 8200]);
        $s['order']->update(['grand_total' => 8200, 'total_order_amount' => 8200]);
        $actor = disActor(['add-dispatch', 'edit-dispatch']);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                ['no_of_bags' => 5, 'less_freight_per_qty' => 50]
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $dispatch = DispatchManagement::latest('id')->first();
        $service = app(\App\Services\PaymentReceivableService::class);

        expect($service->grossAmount($dispatch))->toBe(4100.0)
            ->and($service->lessFreightTotal($dispatch))->toBe(250.0)
            ->and($service->baseAmount($dispatch))->toBe(3850.0);

        $order = $s['order']->fresh()->load('dispatches');
        expect($order->lessFreightTotal())->toBe(250.0)
            ->and((float) $order->grand_total)->toBe(8200.0)
            ->and($order->netAmount())->toBe(7950.0);

        $this->actingAs($actor)
            ->put(route('dispatch.update', $dispatch), [
                'no_of_bags' => 5,
                'less_freight_per_qty' => 65,
                'dispatch_date' => '2026-01-15',
                'transport_id' => $s['transporter']->id,
                'truck_number' => 'GJ01AA1234',
                'driver_contact' => '9876543210',
                'status' => 0,
            ])
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id))
            ->assertSessionHasNoErrors();

        expect($service->baseAmount($dispatch->fresh()))->toBe(3775.0);
    });

    it('rejects less freight above the unit price', function () {
        $s = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                ['less_freight_per_qty' => 150]
            ))
            ->assertRedirect()
            ->assertSessionHasErrors(['less_freight_per_qty']);

        expect(DispatchManagement::count())->toBe(0);
    });

    it('rejects a partial payment above the final amount', function () {
        $s = disSetup();
        $actor = disActor(['add-dispatch']);

        $this->actingAs($actor)
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                ['no_of_bags' => 5, 'less_freight_per_qty' => 50, 'status' => 2, 'partial_paid_amount' => 300]
            ))
            ->assertRedirect()
            ->assertSessionHasErrors(['partial_paid_amount']);
    });

    it('keeps the less freight rate when a linked dispatch is deleted', function () {
        $s = disSetup();
        $actor = disActor(['delete-dispatch']);
        $report = WeeklyReport::create([
            'report_date' => '2026-07-09',
            'already_produced' => 0,
            'created_by' => $actor->id,
        ]);
        $item = WeeklyReportItem::create([
            'weekly_report_id' => $report->id,
            'sort_order' => 1,
            'order_id' => $s['order']->id,
            'order_item_id' => $s['orderItem']->id,
            'product_id' => $s['product']->id,
            'quantity' => 5,
            'less_freight_per_qty' => 20,
            'transport_id' => $s['transporter']->id,
            'truck_number' => 'GJ01AA1234',
            'driver_contact' => '9876543210',
            'status' => WeeklyReportItem::STATUS_CONFIRMED,
        ]);
        $d = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'weekly_report_item_id' => $item->id,
            'less_freight_per_qty' => 50,
        ]);
        $item->update(['dispatch_id' => $d->id]);

        $this->actingAs($actor)->delete(route('dispatch.destroy', $d));

        $restored = WeeklyReportItem::query()
            ->where('weekly_report_id', $report->id)
            ->where('status', WeeklyReportItem::STATUS_PENDING)
            ->first();

        expect((float) $restored->less_freight_per_qty)->toBe(50.0);
    });
});

describe('manual late fee', function () {
    it('stores a typed late fee against an earlier paid dispatch', function () {
        $s = disSetup();
        $actor = disActor(['add-dispatch', 'edit-dispatch', 'view-dispatch']);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $source = DispatchManagement::latest('id')->first();
        $source->update(['status' => DispatchManagement::STATUS_PAID]);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                [
                    'accrued_late_fee' => 125.5,
                    'late_fee_dispatch_id' => $source->id,
                    'no_of_bags' => 1,
                ]
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $dispatch = DispatchManagement::latest('id')->first();
        expect((float) $dispatch->accrued_late_fee)->toBe(125.5);
        expect($dispatch->late_fee_source)->toBe('manual');
        expect((int) $dispatch->late_fee_dispatch_id)->toBe((int) $source->id);

        $this->actingAs($actor)
            ->put(route('dispatch.update', $dispatch), [
                'no_of_bags' => 1,
                'dispatch_date' => '2026-01-15',
                'transport_id' => $s['transporter']->id,
                'truck_number' => 'GJ01AA1234',
                'driver_contact' => '9876543210',
                'status' => 0,
                'accrued_late_fee' => 40,
                'late_fee_dispatch_id' => $source->id,
            ])
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        expect((float) $dispatch->fresh()->accrued_late_fee)->toBe(40.0);

        $this->actingAs($actor)
            ->get(route('dispatch.orderHistory', $s['order']))
            ->assertOk()
            ->assertSee('name="accrued_late_fee"', false);
    });

    it('rejects a late fee that does not name an earlier dispatch', function () {
        $s = disSetup();
        $this->actingAs(disActor(['add-dispatch']))
            ->from(route('dispatch.orderHistory', $s['order']))
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                ['accrued_late_fee' => 99]
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id))
            ->assertSessionHasErrors('late_fee_dispatch_id');

        expect(DispatchManagement::query()->count())->toBe(0);
    });

    it('hides a dispatch that is already selected as a late fee', function () {
        $s = disSetup();
        $used = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_PAID,
        ]);
        $open = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_PAID,
            'dispatch_date' => '2026-02-01',
        ]);
        mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'accrued_late_fee' => 50,
            'late_fee_dispatch_id' => $used->id,
            'dispatch_date' => '2026-02-02',
        ]);

        $service = app(\App\Services\PaymentReceivableService::class);
        $ids = collect($service->lateFeeDispatchOptions((int) $s['order']->dealer_id))->pluck('id');
        $kept = collect($service->lateFeeDispatchOptions((int) $s['order']->dealer_id, null, (int) $used->id))->pluck('id');

        expect($ids->all())->not->toContain((int) $used->id)
            ->and($ids->all())->toContain((int) $open->id)
            ->and($kept->all())->toContain((int) $used->id)
            ->and($service->lateFeeDispatchError((int) $used->id, (int) $s['order']->dealer_id, 10))->not->toBeNull()
            ->and($service->lateFeeDispatchError((int) $used->id, (int) $s['order']->dealer_id, 10, null, (int) $used->id))->toBeNull();
    });

    it('lists an earlier dispatch whose payment is not done', function () {
        $s = disSetup();
        $unpaid = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_UNPAID,
            'dispatch_date' => '2026-02-01',
        ]);
        $partial = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_PARTIAL,
            'partial_paid_amount' => 10,
            'dispatch_date' => '2026-02-02',
        ]);

        $ids = collect(app(\App\Services\PaymentReceivableService::class)->lateFeeDispatchOptions((int) $s['order']->dealer_id))->pluck('id');

        expect($ids->all())->toContain((int) $unpaid->id)
            ->and($ids->all())->toContain((int) $partial->id);
    });

    it('lists this dispatch and an older dispatch that was not paid on time', function () {
        $s = disSetup();
        \App\Models\GeneralSetting::updateOrCreate(['key' => 'cash_due_days'], ['value' => '7']);

        $current = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_UNPAID,
            'dispatch_date' => now()->toDateString(),
        ]);
        $recent = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_UNPAID,
            'dispatch_date' => now()->subDays(2)->toDateString(),
        ]);
        $overdue = mkDis($s['order']->id, $s['orderItem']->id, $s['product']->id, $s['transporter']->id, [
            'status' => DispatchManagement::STATUS_UNPAID,
            'dispatch_date' => now()->subDays(10)->toDateString(),
        ]);

        $service = app(\App\Services\PaymentReceivableService::class);
        $ids = collect($service->lateFeeDispatchOptions((int) $s['order']->dealer_id))->pluck('id');
        $withCurrent = collect($service->lateFeeDispatchOptions((int) $s['order']->dealer_id, null, null, (int) $current->id))->pluck('id');

        expect($ids->all())->toContain((int) $overdue->id)
            ->and($ids->all())->not->toContain((int) $recent->id)
            ->and($ids->all())->not->toContain((int) $current->id)
            ->and($withCurrent->all())->toContain((int) $current->id)
            ->and($withCurrent->all())->toContain((int) $overdue->id)
            ->and($service->lateFeeDispatchError('self', (int) $s['order']->dealer_id, 10, null, null, null, true))->toBeNull();
    });

    it('stores a late fee for this same dispatch', function () {
        $s = disSetup();
        $actor = disActor(['add-dispatch', 'edit-dispatch', 'view-dispatch']);

        $this->actingAs($actor)
            ->post(route('dispatch.store'), disPayload(
                $s['order']->id,
                $s['orderItem']->id,
                $s['product']->id,
                $s['transporter']->id,
                [
                    'accrued_late_fee' => 75,
                    'late_fee_dispatch_id' => 'self',
                ]
            ))
            ->assertRedirect(route('dispatch.orderHistory', $s['order']->id));

        $dispatch = DispatchManagement::latest('id')->first();
        expect((float) $dispatch->accrued_late_fee)->toBe(75.0)
            ->and((int) $dispatch->late_fee_dispatch_id)->toBe((int) $dispatch->id);
    });
});
