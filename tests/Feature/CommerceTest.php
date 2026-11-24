<?php

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\PickupPoint;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Support\EnumCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config()->set('commerce.courier_delivery_amount', '0.00');
});

function commerceProduct(int $stock = 3): Product
{
    $category = ProductCategory::create(['name' => 'Тест', 'code' => 'test-'.uniqid()]);
    $product = Product::create(['name' => 'Товар', 'price' => '125.50', 'category_id' => $category->id]);
    app(InventoryService::class)->adjust($product->id, $stock);

    return $product;
}

function commerceAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    return $admin;
}

function courierOrderData(Product $product, int $quantity = 2, string $paymentMethod = 'on_delivery'): array
{
    return [
        'customer_name' => 'Иван Иванов',
        'customer_email' => 'ivan@example.test',
        'customer_phone' => '+79990000000',
        'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
        'payment_method' => $paymentMethod,
        'delivery' => [
            'method' => 'courier', 'recipient_name' => 'Иван Иванов',
            'recipient_phone' => '+79990000000', 'city' => 'Москва',
            'street' => 'Лесная', 'house' => '10',
        ],
    ];
}

it('creates a guest order from server prices and reserves stock', function () {
    config()->set('commerce.courier_delivery_amount', '99.00');
    $product = commerceProduct();
    $response = $this->postJson('/shop/orders', courierOrderData($product), ['Idempotency-Key' => (string) Str::uuid()]);

    $response->assertCreated()->assertJsonPath('total', '350.00')->assertJsonPath('status', 'confirmed')
        ->assertJsonPath('payment_method', 'on_delivery');
    $order = Order::firstOrFail();
    expect($order->user_id)->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->payment_method)->toBe(PaymentMethod::OnDelivery)
        ->and($order->payment->status)->toBe(PaymentStatus::Pending)
        ->and($order->items->first()->reservation->status)->toBe(ReservationStatus::Active)
        ->and($order->items->first()->unit_price)->toBe('125.50')
        ->and($order->items->first()->quantity)->toBe(2)
        ->and($order->delivery->fresh()->method)->toBe(DeliveryMethod::Courier)
        ->and($order->delivery->city)->toBe('Москва');
    expect(InventoryBalance::find($product->id)->reserved)->toBe(2);

    $product->update(['name' => 'Новое название', 'price' => '999.00']);
    expect($order->items->first()->fresh()->name)->toBe('Товар');
    expect($order->items->first()->fresh()->unit_price)->toBe('125.50');
});

it('rejects quantities above available stock without a partial order', function () {
    $product = commerceProduct(1);
    $this->postJson('/shop/orders', courierOrderData($product, 2), ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
    expect(Order::count())->toBe(0)
        ->and(InventoryBalance::find($product->id)->reserved)->toBe(0);
});

it('rejects an unknown delivery method', function () {
    $product = commerceProduct();
    $payload = courierOrderData($product);
    $payload['delivery']['method'] = 'unknown';

    $this->postJson('/shop/orders', $payload, ['Idempotency-Key' => (string) Str::uuid()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('delivery.method');
    expect(Order::count())->toBe(0);
});

it('stores status IDs with foreign keys and keeps enum values for application logic', function () {
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));

    foreach ([
        'orders' => ['order_statuses', $order->id],
        'order_deliveries' => ['delivery_statuses', $order->delivery->id],
        'payments' => ['payment_statuses', $order->payment->id],
        'stock_reservations' => ['reservation_statuses', $order->items->first()->reservation->id],
    ] as $table => [$catalog, $id]) {
        expect(Schema::hasColumn($table, 'status_id'))->toBeTrue()
            ->and(Schema::hasColumn($table, 'status'))->toBeFalse();
        $statusId = DB::table($table)->where('id', $id)->value('status_id');
        expect(DB::table($catalog)->where('id', $statusId)->exists())->toBeTrue();
    }
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);

    expect(fn () => DB::table('orders')->where('id', $order->id)->update(['status_id' => 999999]))
        ->toThrow(QueryException::class);
    expect(Schema::hasColumn('order_deliveries', 'method_id'))->toBeTrue()
        ->and(Schema::hasColumn('order_deliveries', 'method'))->toBeFalse()
        ->and(DB::table('delivery_methods')->where('id', $order->delivery->method_id)->value('code'))->toBe('courier');
    expect(fn () => DB::table('order_deliveries')->where('id', $order->delivery->id)->update(['method_id' => 999999]))
        ->toThrow(QueryException::class);
    expect(Schema::hasColumn('orders', 'payment_method_id'))->toBeTrue()
        ->and(Schema::hasColumn('orders', 'payment_method'))->toBeFalse()
        ->and(Schema::hasColumn('payments', 'method_id'))->toBeFalse()
        ->and(DB::table('payment_methods')->where('id', $order->payment_method_id)->value('code'))->toBe('on_delivery');
    expect(fn () => DB::table('payments')->where('id', $order->payment->id)->update(['status_id' => 999999]))
        ->toThrow(QueryException::class);
});

it('detects a catalog that differs from the application enum', function () {
    DB::table('order_statuses')->insert([
        'code' => 'unknown', 'name' => 'unknown', 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(fn () => (new EnumCatalog)->id(OrderStatus::Confirmed))->toThrow(LogicException::class);
});

it('provides Russian names for every commerce status and method', function () {
    foreach (['order_statuses', 'delivery_statuses', 'payment_statuses', 'refund_statuses', 'reservation_statuses', 'delivery_methods', 'payment_methods'] as $table) {
        foreach (DB::table($table)->get(['code', 'name']) as $status) {
            expect($status->name)->not->toBe($status->code)
                ->and(preg_match('/[А-Яа-яЁё]/u', $status->name))->toBe(1);
        }
    }
});

it('supports pickup for an authenticated buyer and preserves the point address', function () {
    $product = commerceProduct();
    $point = PickupPoint::create(['code' => 'center', 'name' => 'Центр', 'address' => 'Москва, Центр, 1']);
    $user = User::factory()->create();
    $payload = courierOrderData($product, 1);
    $payload['delivery'] = [
        'method' => 'pickup', 'recipient_name' => 'Иван Иванов',
        'recipient_phone' => '+79990000000', 'pickup_point_id' => $point->id,
    ];
    $this->actingAs($user)->postJson('/shop/orders', $payload, ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    $order = Order::firstOrFail();
    $point->update(['address' => 'Новый адрес']);
    expect($order->user_id)->toBe($user->id)
        ->and($order->delivery->fresh()->method)->toBe(DeliveryMethod::Pickup)
        ->and($order->delivery->methodName())->toBe('Самовывоз')
        ->and($order->delivery->address_snapshot)->toBe('Москва, Центр, 1');

    $orders = app(OrderService::class);
    expect(fn () => $orders->updateDelivery($order, DeliveryStatus::Delivered))
        ->toThrow(ValidationException::class);
    expect($order->delivery->fresh()->status)->toBe(DeliveryStatus::Pending);

    $orders->updateDelivery($order, DeliveryStatus::Preparing);
    $orders->updateDelivery($order, DeliveryStatus::ReadyForPickup);
    expect(InventoryBalance::find($product->id)->on_hand)->toBe(3);
    $orders->updateDelivery($order, DeliveryStatus::Delivered);
    expect(InventoryBalance::find($product->id)->on_hand)->toBe(2);
});

it('rejects online checkout while manual payments are in use', function () {
    $product = commerceProduct();
    $this->postJson('/shop/orders', courierOrderData($product, 1, 'online'), [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertUnprocessable();
    expect(Order::count())->toBe(0);
});

it('completes a delivered order when the admin confirms payment', function () {
    $product = commerceProduct();
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $service = app(OrderService::class);
    $service->updateDelivery($order, DeliveryStatus::Preparing);
    $service->updateDelivery($order, DeliveryStatus::InTransit);
    $service->updateDelivery($order, DeliveryStatus::Delivered);
    expect($order->fresh()->status)->toBe(OrderStatus::Processing)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Pending);

    $admin = commerceAdmin();
    $this->actingAs($admin)->put(route('dashboard.orders.payment.status', $order), [
        'status' => PaymentStatus::Succeeded->value,
    ])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->paymentChanges()->count())->toBe(1);
});

it('does not duplicate an order when checkout is retried with the same key', function () {
    $product = commerceProduct(2);
    $payload = courierOrderData($product, 1);
    $headers = ['Idempotency-Key' => (string) Str::uuid()];
    $first = $this->postJson('/shop/orders', $payload, $headers)->assertCreated();
    $second = $this->postJson('/shop/orders', $payload, $headers)->assertCreated();
    expect($second->json('number'))->toBe($first->json('number'))
        ->and(Order::count())->toBe(1)
        ->and(InventoryBalance::find($product->id)->reserved)->toBe(1);

    $this->postJson('/shop/orders', courierOrderData($product, 2), $headers)->assertUnprocessable();
});

it('restocks only after a failed courier delivery is physically returned', function () {
    $product = commerceProduct(1);
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $orders = app(OrderService::class);
    $orders->updateDelivery($order, DeliveryStatus::Preparing);
    $orders->updateDelivery($order, DeliveryStatus::InTransit);
    $orders->updateDelivery($order, DeliveryStatus::Failed);
    expect(InventoryBalance::find($product->id)->on_hand)->toBe(0);

    $orders->returnFailedDelivery($order);
    expect(InventoryBalance::find($product->id)->on_hand)->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::Returned);
});

it('requires an admin account for dashboard orders', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer)->get('/dashboard/orders')->assertForbidden();
    $customer->forceFill(['is_admin' => true])->save();
    $this->actingAs($customer)->get('/dashboard/orders')->assertOk();
    $this->actingAs($customer)->get('/dashboard/pickup-points')->assertOk();

    $product = commerceProduct();
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $this->actingAs($customer)->get('/dashboard/orders/'.$order->id)
        ->assertOk()
        ->assertSee('Курьерская доставка')
        ->assertSee('Оплата при получении')
        ->assertSee('value="preparing"', false)
        ->assertSee('value="in_transit"', false)
        ->assertSee('value="ready_for_pickup"', false);
    $this->actingAs($customer)->put('/dashboard/orders/'.$order->id.'/delivery', ['status' => 'preparing'])
        ->assertRedirect();
    $this->actingAs($customer)->get('/dashboard/orders/'.$order->id)
        ->assertOk()
        ->assertSee('value="in_transit"', false)
        ->assertSee('Готовится')
        ->assertSee('value="ready_for_pickup"', false);
    DB::table('delivery_statuses')->where('code', 'in_transit')->update(['name' => 'Передан курьеру']);
    $this->actingAs($customer)->get('/dashboard/orders/'.$order->id)
        ->assertOk()
        ->assertSee('value="in_transit"', false)
        ->assertSee('Передан курьеру');
    $this->actingAs($customer)->get('/dashboard/products/'.$product->id.'/edit')->assertOk();
});

it('lets an admin use every order status and restores stock on a reverse transition', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $product = commerceProduct();
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $statusUrl = route('dashboard.orders.status', $order);

    $this->actingAs($admin)->get(route('dashboard.orders.show', $order))
        ->assertOk()
        ->assertSee('value="processing"', false)
        ->assertSee('value="completed"', false)
        ->assertSee('value="cancelled"', false)
        ->assertSee('В обработке');
    $this->put($statusUrl, ['status' => OrderStatus::Completed->value])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(InventoryBalance::find($product->id)->on_hand)->toBe(2);

    $this->put($statusUrl, ['status' => OrderStatus::Processing->value])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Processing)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::Preparing)
        ->and($order->items->first()->reservation->fresh()->status)->toBe(ReservationStatus::Active)
        ->and(InventoryBalance::find($product->id)->on_hand)->toBe(3)
        ->and(InventoryBalance::find($product->id)->reserved)->toBe(1);

    $this->put($statusUrl, ['status' => OrderStatus::Completed->value])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and(InventoryBalance::find($product->id)->on_hand)->toBe(2);
});

it('cancels a handed-over order without creating a refund and can reopen it', function () {
    $admin = commerceAdmin();
    $product = commerceProduct(1);
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $statusUrl = route('dashboard.orders.status', $order);
    $this->actingAs($admin)->put($statusUrl, ['status' => OrderStatus::Completed->value])->assertRedirect();
    $this->put(route('dashboard.orders.payment.status', $order), [
        'status' => PaymentStatus::Succeeded->value,
    ])->assertRedirect();
    $this->put($statusUrl, ['status' => OrderStatus::Cancelled->value])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::Returned)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->items->first()->reservation->fresh()->status)->toBe(ReservationStatus::Released)
        ->and(InventoryBalance::find($product->id)->on_hand)->toBe(1)
        ->and(DB::table('payment_refunds')->count())->toBe(0);

    $this->put($statusUrl, ['status' => OrderStatus::Confirmed->value])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->items->first()->reservation->fresh()->status)->toBe(ReservationStatus::Active);
});

it('requires admin access and a valid target for manual order status updates', function () {
    $customer = User::factory()->create();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $statusUrl = route('dashboard.orders.status', $order);

    $this->actingAs($customer)->put($statusUrl, ['status' => OrderStatus::Processing->value])
        ->assertForbidden();
    $customer->forceFill(['is_admin' => true])->save();
    $this->actingAs($customer)->put($statusUrl, ['status' => 'unknown'])
        ->assertSessionHasErrors('status');
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
});

it('switches delivery methods, requires destination data, and recalculates the total', function () {
    config()->set('commerce.pickup_delivery_amount', '25.00');
    config()->set('commerce.courier_delivery_amount', '99.00');
    $admin = commerceAdmin();
    $product = commerceProduct(1);
    $order = app(OrderService::class)->place(courierOrderData($product, 1));
    $point = PickupPoint::create([
        'code' => 'admin-point', 'name' => 'Пункт', 'address' => 'Москва, 1', 'is_active' => true,
    ]);

    $this->actingAs($admin)->put(route('dashboard.orders.delivery', $order), [
        'status' => DeliveryStatus::ReadyForPickup->value,
    ])->assertSessionHasErrors('pickup_point_id');
    expect($order->delivery->fresh()->method)->toBe(DeliveryMethod::Courier);

    $this->put(route('dashboard.orders.delivery', $order), [
        'status' => DeliveryStatus::ReadyForPickup->value,
        'pickup_point_id' => $point->id,
    ])->assertRedirect();
    expect($order->delivery->fresh()->method)->toBe(DeliveryMethod::Pickup)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::ReadyForPickup)
        ->and($order->delivery->fresh()->address_snapshot)->toBe('Москва, 1')
        ->and($order->fresh()->total)->toBe('150.50')
        ->and(InventoryBalance::find($product->id)->reserved)->toBe(1);

    $this->put(route('dashboard.orders.delivery', $order), [
        'status' => DeliveryStatus::InTransit->value,
        'city' => 'Москва', 'street' => 'Лесная', 'house' => '10',
    ])->assertRedirect();
    expect($order->delivery->fresh()->method)->toBe(DeliveryMethod::Courier)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::InTransit)
        ->and($order->fresh()->total)->toBe('224.50')
        ->and(InventoryBalance::find($product->id)->on_hand)->toBe(0);
});

it('changes the payment method without creating another payment', function () {
    $admin = commerceAdmin();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $paymentId = $order->payment->id;

    $this->actingAs($admin)->put(route('dashboard.orders.payment-method', $order), [
        'method' => PaymentMethod::Online->value,
    ])->assertRedirect();
    expect($order->fresh()->payment_method)->toBe(PaymentMethod::Online)
        ->and($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->payment->fresh()->id)->toBe($paymentId)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(DB::table('payments')->where('order_id', $order->id)->count())->toBe(1)
        ->and($order->paymentChanges()->count())->toBe(1);
});

it('shows archived payment attempts and pending refunds in the dashboard', function () {
    $admin = commerceAdmin();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $order->paymentChanges()->create([
        'legacy_payment_id' => 123,
        'has_pending_refund' => true,
        'description' => 'Ранее: платёж #123; возврат #5 · Ожидает',
        'created_at' => now(),
    ]);

    $this->actingAs($admin)->get(route('dashboard.orders.show', $order))
        ->assertOk()
        ->assertSee('История оплаты (1)')
        ->assertSee('Ожидают возврата: 1')
        ->assertSee('Ранее: платёж #123');
});

it('edits the current payment and shows a price difference after payment', function () {
    $admin = commerceAdmin();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $payment = $order->payment;
    $this->actingAs($admin)->put(route('dashboard.orders.payment.status', $order), [
        'status' => PaymentStatus::Succeeded->value,
    ])->assertRedirect();

    $this->put(route('dashboard.orders.delivery', $order), [
        'status' => DeliveryStatus::Preparing->value,
        'delivery_amount' => '99.00',
    ])->assertRedirect();
    expect($order->fresh()->total)->toBe('224.50')
        ->and($payment->fresh()->amount)->toBe('125.50');
    $this->get(route('dashboard.orders.show', $order))->assertSee('Недоплата: 99.00 ₽');

    $this->put(route('dashboard.orders.payment.status', $order), [
        'status' => PaymentStatus::Failed->value,
    ])->assertRedirect();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($payment->fresh()->paid_at)->toBeNull()
        ->and($payment->fresh()->amount)->toBe('224.50')
        ->and(DB::table('payments')->where('order_id', $order->id)->count())->toBe(1);
});

it('rolls back a reopening when another order uses the available stock', function () {
    $admin = commerceAdmin();
    $product = commerceProduct(1);
    $first = app(OrderService::class)->place(courierOrderData($product, 1));
    $this->actingAs($admin)->put(route('dashboard.orders.status', $first), [
        'status' => OrderStatus::Cancelled->value,
    ])->assertRedirect();
    $second = app(OrderService::class)->place(courierOrderData($product, 1));

    $this->put(route('dashboard.orders.status', $first), [
        'status' => OrderStatus::Confirmed->value,
    ])->assertSessionHasErrors('stock');
    expect($first->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($first->items->first()->reservation->fresh()->status)->toBe(ReservationStatus::Released)
        ->and($second->items->first()->reservation->fresh()->status)->toBe(ReservationStatus::Active)
        ->and(InventoryBalance::find($product->id)->reserved)->toBe(1);
});

it('accepts a manual delivery price when the new tariff is not configured', function () {
    $admin = commerceAdmin();
    $point = PickupPoint::create([
        'code' => 'manual-price-point', 'name' => 'Пункт', 'address' => 'Москва, 2', 'is_active' => true,
    ]);
    $payload = courierOrderData(commerceProduct(), 1);
    $payload['delivery'] = [
        'method' => DeliveryMethod::Pickup->value,
        'recipient_name' => 'Иван Иванов', 'recipient_phone' => '+79990000000',
        'pickup_point_id' => $point->id,
    ];
    $order = app(OrderService::class)->place($payload);
    config()->set('commerce.courier_delivery_amount', null);

    $this->actingAs($admin)->put(route('dashboard.orders.delivery', $order), [
        'method' => DeliveryMethod::Courier->value,
        'status' => DeliveryStatus::Pending->value,
        'city' => 'Москва', 'street' => 'Лесная', 'house' => '10',
    ])->assertSessionHasErrors('delivery_amount');
    $this->put(route('dashboard.orders.delivery', $order), [
        'method' => DeliveryMethod::Courier->value,
        'status' => DeliveryStatus::Pending->value,
        'city' => 'Москва', 'street' => 'Лесная', 'house' => '10',
        'delivery_amount' => '45.00',
    ])->assertRedirect();
    expect($order->delivery->fresh()->method)->toBe(DeliveryMethod::Courier)
        ->and($order->fresh()->delivery_amount)->toBe('45.00')
        ->and($order->fresh()->total)->toBe('170.50');
});

it('keeps payment status when the admin changes method after delivery', function () {
    $admin = commerceAdmin();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $this->actingAs($admin)->put(route('dashboard.orders.status', $order), [
        'status' => OrderStatus::Completed->value,
    ])->assertRedirect();
    $this->put(route('dashboard.orders.payment-method', $order), [
        'method' => PaymentMethod::Online->value,
    ])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($order->delivery->fresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($order->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(DB::table('payments')->where('order_id', $order->id)->count())->toBe(1);
});

it('rejects payment status changes from a non-admin', function () {
    $customer = User::factory()->create();
    $order = app(OrderService::class)->place(courierOrderData(commerceProduct(), 1));
    $this->actingAs($customer)->put(route('dashboard.orders.payment.status', $order), [
        'status' => PaymentStatus::Succeeded->value,
    ])->assertForbidden();
    expect($order->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('does not allow courier checkout before a delivery price is configured', function () {
    config()->set('commerce.courier_delivery_amount', null);
    $product = commerceProduct();
    $this->postJson('/shop/orders', courierOrderData($product), [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertUnprocessable();
    expect(Order::count())->toBe(0);
});
