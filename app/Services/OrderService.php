<?php

namespace App\Services;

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
use App\Support\EnumCatalog;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ValueError;

/**
 * Manage order placement, payment, delivery, and cancellation.
 */
class OrderService
{
    /**
     * @param InventoryService $inventory
     */
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param array $data
     * @param ?int $userId
     *
     * @return Order
     *
     * @throws QueryException
     * @throws ValidationException
     * @throws ValueError
     */
    public function place(array $data, ?int $userId = null): Order
    {
        $checkoutKey = $data['checkout_key'] ?? (string) Str::uuid();
        $fingerprintData = $data;
        unset($fingerprintData['checkout_key']);
        ksort($fingerprintData);
        ksort($fingerprintData['delivery']);
        foreach ($fingerprintData['items'] as &$item) {
            ksort($item);
        }
        unset($item);
        usort($fingerprintData['items'], fn ($a, $b) => $a['product_id'] <=> $b['product_id']);
        $fingerprint = hash('sha256', json_encode([$userId, $fingerprintData], JSON_THROW_ON_ERROR));
        if ($existing = Order::query()->where('checkout_key', $checkoutKey)->first()) {
            return $this->matchingCheckout($existing, $fingerprint);
        }

        try {
            return DB::transaction(function () use ($data, $userId, $checkoutKey, $fingerprint) {
            $requested = collect($data['items'])->keyBy('product_id')->sortKeys();
            $ids = $requested->keys()->all();
            $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');
            $balances = InventoryBalance::query()->whereIn('product_id', $ids)
                ->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');
            $subtotal = 0;
            foreach ($requested as $id => $line) {
                $product = $products->get($id);
                $balance = $balances->get($id);
                if (! $product || ! $product->is_active || ! $balance || $balance->on_hand - $balance->reserved < $line['quantity']) {
                    throw ValidationException::withMessages(['items' => 'Товар недоступен в указанном количестве.']);
                }
                $lineAmount = Money::toKopeks($product->price) * $line['quantity'];
                if ($lineAmount > Money::MAX_KOPEKS || $subtotal + $lineAmount > Money::MAX_KOPEKS) {
                    throw ValidationException::withMessages(['items' => 'Сумма заказа слишком велика.']);
                }
                $subtotal += $lineAmount;
            }

            $delivery = $data['delivery'];
            $method = DeliveryMethod::from($delivery['method']);
            $pickupPoint = null;
            if ($method->isPickup()) {
                $pickupPoint = PickupPoint::query()->whereKey($delivery['pickup_point_id'])->where('is_active', true)->first();
                if (! $pickupPoint) {
                    throw ValidationException::withMessages(['delivery.pickup_point_id' => 'Точка самовывоза недоступна.']);
                }
            }
            $configuredAmount = config('commerce.'.$method->value.'_delivery_amount');
            if ($configuredAmount === null || $configuredAmount === '') {
                throw ValidationException::withMessages(['delivery.method' => 'Стоимость доставки не настроена.']);
            }
            $deliveryAmount = Money::toKopeks((string) $configuredAmount);
            if ($subtotal + $deliveryAmount > Money::MAX_KOPEKS) {
                throw ValidationException::withMessages(['delivery.method' => 'Сумма заказа слишком велика.']);
            }
            $paymentMethod = PaymentMethod::from($data['payment_method']);
            if ($paymentMethod === PaymentMethod::Online) {
                throw ValidationException::withMessages(['payment_method' => 'Онлайн-оплата пока недоступна.']);
            }
            $order = Order::create([
                'number' => 'ORD-'.Str::ulid(),
                'checkout_key' => $checkoutKey,
                'checkout_fingerprint' => $fingerprint,
                'user_id' => $userId,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'customer_phone' => $data['customer_phone'],
                'status' => OrderStatus::Confirmed,
                'payment_method' => $paymentMethod,
                'currency' => 'RUB',
                'subtotal' => Money::fromKopeks($subtotal),
                'delivery_amount' => Money::fromKopeks($deliveryAmount),
                'total' => Money::fromKopeks($subtotal + $deliveryAmount),
                'placed_at' => now(),
                'expires_at' => null,
            ]);

            foreach ($requested as $id => $line) {
                $product = $products->get($id);
                $item = $order->items()->create([
                    'product_id' => $id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $line['quantity'],
                    'total' => Money::fromKopeks(Money::toKopeks($product->price) * $line['quantity']),
                ]);
                $balances->get($id)->increment('reserved', $line['quantity']);
                $item->reservation()->create([
                    'quantity' => $line['quantity'],
                    'status' => ReservationStatus::Active,
                    'expires_at' => null,
                ]);
            }

            $order->delivery()->create([
                'method' => $method,
                'status' => DeliveryStatus::Pending,
                'recipient_name' => $delivery['recipient_name'],
                'recipient_phone' => $delivery['recipient_phone'],
                'pickup_point_id' => $pickupPoint?->id,
                'address_snapshot' => $pickupPoint?->address,
                'postal_code' => $method === DeliveryMethod::Courier ? ($delivery['postal_code'] ?? null) : null,
                'region' => $method === DeliveryMethod::Courier ? ($delivery['region'] ?? null) : null,
                'city' => $method === DeliveryMethod::Courier ? $delivery['city'] : null,
                'street' => $method === DeliveryMethod::Courier ? $delivery['street'] : null,
                'house' => $method === DeliveryMethod::Courier ? $delivery['house'] : null,
                'apartment' => $method === DeliveryMethod::Courier ? ($delivery['apartment'] ?? null) : null,
                'amount' => Money::fromKopeks($deliveryAmount),
            ]);
            $order->payment()->create([
                'status' => PaymentStatus::Pending,
                'amount' => $order->total,
                'currency' => 'RUB',
            ]);

            return $order->load('items', 'delivery', 'payment');
            }, 3);
        } catch (QueryException $exception) {
            if ($existing = Order::query()->where('checkout_key', $checkoutKey)->first()) {
                return $this->matchingCheckout($existing, $fingerprint);
            }
            throw $exception;
        }
    }

    /**
     * @param Order $order
     *
     * @return void
     *
     * @throws ValidationException
     */
    public function cancel(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->allowsCancellation()
                || $locked->delivery->handed_over_at) {
                throw ValidationException::withMessages(['order' => 'Отмена заказа недоступна.']);
            }
            $this->cancelLocked($locked);
        }, 3);
    }

    /**
     * @return int
     */
    public function expireUnpaid(): int
    {
        $count = 0;
        foreach (Order::query()->where('status_id', app(EnumCatalog::class)->id(OrderStatus::AwaitingPayment))->where('expires_at', '<=', now())->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$count) {
                $order = Order::query()->whereKey($id)->lockForUpdate()->first();
                if ($order && $order->status === OrderStatus::AwaitingPayment && $order->expires_at->isPast()
                    && $order->payment()->firstOrFail()->status !== PaymentStatus::Succeeded) {
                    $this->cancelLocked($order);
                    $count++;
                }
            }, 3);
        }
        return $count;
    }

    /**
     * @param Order $order
     * @param OrderStatus $status
     *
     * @return void
     *
     * @throws ValidationException
     */
    public function updateOrderStatus(Order $order, OrderStatus $status): void
    {
        app(AdminOrderService::class)->updateStatus($order, $status);
    }

    /**
     * @param Order $order
     * @param DeliveryStatus $status
     *
     * @return void
     *
     * @throws ValidationException
     */
    public function updateDelivery(Order $order, DeliveryStatus $status): void
    {
        DB::transaction(function () use ($order, $status) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $delivery = $order->delivery;

            if (!$order->status->allowsDeliveryUpdate()) {
                throw ValidationException::withMessages(['order' => 'Заказ не готов к доставке.']);
            }

            if (! $delivery->status->canTransitionTo($status, $delivery->method)) {
                throw ValidationException::withMessages(['delivery' => 'Недопустимый переход статуса доставки.']);
            }

            if (
                $status === DeliveryStatus::InTransit
                || ($delivery->method->isPickup() && $status === DeliveryStatus::Delivered)
            ) {
                $this->consumeReservations($order);
            }

            $delivery->update([
                'status' => $status,
                'handed_over_at' => in_array(
                    $status,
                    [DeliveryStatus::InTransit, DeliveryStatus::Delivered],
                    true
                ) && !$delivery->handed_over_at ? now() : $delivery->handed_over_at,
                'delivered_at' => $status === DeliveryStatus::Delivered ? now() : null,
            ]);

            if ($order->status === OrderStatus::Confirmed) {
                $order->update(['status' => OrderStatus::Processing]);
            }

            $this->completeIfReady($order);
        }, 3);
    }

    /**
     * @param Order $order
     *
     * @return void
     *
     * @throws ValidationException
     */
    public function returnFailedDelivery(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->delivery->method !== DeliveryMethod::Courier || $order->delivery->status !== DeliveryStatus::Failed) {
                throw ValidationException::withMessages(['delivery' => 'Возврат недоступен.']);
            }
            foreach ($order->items()->with('reservation')->orderBy('product_id')->get() as $item) {
                $this->inventory->returnSale($item->reservation);
            }
            $order->delivery->update(['status' => DeliveryStatus::Returned]);
            $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
        }, 3);
    }

    /**
     * @param Order $order
     *
     * @return void
     */
    private function cancelLocked(Order $order): void
    {
        foreach ($order->items()->with('reservation')->orderBy('product_id')->get() as $item) {
            $this->inventory->release($item->reservation);
        }
        $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
        $order->delivery->update(['status' => DeliveryStatus::Cancelled]);
    }

    /**
     * @param Order $order
     *
     * @return void
     */
    private function consumeReservations(Order $order): void
    {
        foreach ($order->items()->with('reservation')->orderBy('product_id')->get() as $item) {
            $this->inventory->consume($item->reservation);
        }
    }

    /**
     * @param Order $order
     *
     * @return void
     */
    private function completeIfReady(Order $order): void
    {
        if ($order->delivery->fresh()->status === DeliveryStatus::Delivered
            && $order->payment()->firstOrFail()->status === PaymentStatus::Succeeded) {
            $order->update(['status' => OrderStatus::Completed, 'completed_at' => now()]);
        }
    }

    /**
     * @param Order $order
     * @param string $fingerprint
     *
     * @return Order
     *
     * @throws ValidationException
     */
    private function matchingCheckout(Order $order, string $fingerprint): Order
    {
        if (! hash_equals($order->checkout_fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['checkout_key' => 'Ключ оформления уже использован для другого заказа.']);
        }

        return $order->load('items', 'delivery', 'payment');
    }
}
