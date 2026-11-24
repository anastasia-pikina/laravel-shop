<?php

namespace App\Services;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\PickupPoint;
use App\Support\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use ValueError;

/**
 * Apply dashboard corrections to orders and their dependent records.
 */
class AdminOrderService
{
    /**
     * @param InventoryService $inventory
     */
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param Order $order
     * @param OrderStatus $status
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     */
    public function updateStatus(Order $order, OrderStatus $status, ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $status, $actorId) {
            $order = $this->lockedOrder($order);
            if ($order->status === $status) {
                return;
            }
            $delivery = $order->delivery()->lockForUpdate()->firstOrFail();

            if ($status === OrderStatus::Cancelled) {
                $this->cancel($order, $delivery, null, $actorId);
                return;
            }

            if ($status === OrderStatus::AwaitingPayment) {
                $this->reconcileStock($order, ReservationStatus::Active, $actorId);
                $this->setDeliveryStatus($delivery, DeliveryStatus::Pending);
                $this->setOrderStatus($order, $status);
                return;
            }

            if ($status === OrderStatus::Completed) {
                $this->reconcileStock($order, ReservationStatus::Consumed, $actorId);
                $this->setDeliveryStatus($delivery, DeliveryStatus::Delivered);
                $this->setOrderStatus($order, $status);
                return;
            }

            $this->reconcileStock($order, ReservationStatus::Active, $actorId);
            $this->setDeliveryStatus($delivery, $status === OrderStatus::Confirmed
                ? DeliveryStatus::Pending : DeliveryStatus::Preparing);
            $this->setOrderStatus($order, $status);
        }, 3);
    }

    /**
     * @param Order $order
     * @param DeliveryStatus $status
     * @param array $data
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     * @throws ValueError
     */
    public function updateDelivery(Order $order, DeliveryStatus $status, array $data = [], ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $status, $data, $actorId) {
            $order = $this->lockedOrder($order);
            $delivery = $order->delivery()->lockForUpdate()->firstOrFail();
            $requestedMethod = isset($data['method']) ? DeliveryMethod::from($data['method']) : $delivery->method;
            $method = $requestedMethod !== $delivery->method && $status === $delivery->status
                ? $requestedMethod
                : match ($status) {
                    DeliveryStatus::ReadyForPickup => DeliveryMethod::Pickup,
                    DeliveryStatus::InTransit, DeliveryStatus::Failed => DeliveryMethod::Courier,
                    default => $requestedMethod,
                };
            $methodChanged = $method !== $delivery->method;
            if ($methodChanged && $status === $delivery->status
                && (($method->isPickup() && in_array($status, [DeliveryStatus::InTransit, DeliveryStatus::Failed], true))
                    || ($method->isCourier() && $status === DeliveryStatus::ReadyForPickup))) {
                $status = DeliveryStatus::Preparing;
            }

            $details = $this->deliveryDetails($delivery, $method, $methodChanged, $data);
            $amount = $this->deliveryAmount($order, $delivery, $method, $methodChanged, $data);
            $delivery->update(array_merge($details, [
                'method' => $method,
                'amount' => $amount,
            ]));
            $order->update([
                'delivery_amount' => $amount,
                'total' => Money::fromKopeks(Money::toKopeks($order->subtotal) + Money::toKopeks($amount)),
            ]);

            $payment = $order->payment()->lockForUpdate()->firstOrFail();
            if ($payment->status !== PaymentStatus::Succeeded && $payment->amount !== $order->total) {
                $previousAmount = $payment->amount;
                $payment->update(['amount' => $order->total]);
                $this->logPaymentChange($order, $actorId, 'Сумма к оплате: '.$previousAmount.' → '.$order->total.' ₽');
            }

            if (in_array($status, [DeliveryStatus::Returned, DeliveryStatus::Cancelled], true)) {
                $this->cancel($order, $delivery, $status, $actorId);
                return;
            }

            $desiredStock = in_array($status, [DeliveryStatus::Pending, DeliveryStatus::Preparing, DeliveryStatus::ReadyForPickup], true)
                ? ReservationStatus::Active : ReservationStatus::Consumed;
            $this->reconcileStock($order, $desiredStock, $actorId);
            $this->setDeliveryStatus($delivery, $status);
            $nextStatus = match (true) {
                $status === DeliveryStatus::Delivered && $this->hasActiveSuccess($order) => OrderStatus::Completed,
                $status === DeliveryStatus::Pending && $order->payment_method === PaymentMethod::Online
                    && !$this->hasActiveSuccess($order) => OrderStatus::AwaitingPayment,
                $status === DeliveryStatus::Pending => OrderStatus::Confirmed,
                default => OrderStatus::Processing,
            };
            $this->setOrderStatus($order, $nextStatus);
        }, 3);
    }

    /**
     * @param Order $order
     * @param PaymentMethod $method
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     */
    public function updatePaymentMethod(Order $order, PaymentMethod $method, ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $method, $actorId) {
            $order = $this->lockedOrder($order);
            if ($order->payment_method === $method) {
                return;
            }
            $previousMethod = $order->paymentMethodName();
            $order->update(['payment_method' => $method]);
            $this->logPaymentChange($order, $actorId,
                'Способ оплаты: '.$previousMethod.' → '.$order->paymentMethodName());
        }, 3);
    }

    /**
     * @param Order $order
     * @param PaymentStatus $status
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     */
    public function updatePaymentStatus(Order $order, PaymentStatus $status, ?int $actorId = null): void
    {
        DB::transaction(function () use ($order, $status, $actorId) {
            $order = $this->lockedOrder($order);
            $payment = $order->payment()->lockForUpdate()->firstOrFail();
            if ($payment->status === $status) {
                return;
            }
            $previousStatus = $payment->statusName();
            $payment->update([
                'status' => $status,
                'paid_at' => $status === PaymentStatus::Succeeded ? now() : null,
                'amount' => $status === PaymentStatus::Succeeded ? $payment->amount : $order->total,
            ]);
            $this->logPaymentChange($order, $actorId,
                'Статус оплаты: '.$previousStatus.' → '.$payment->statusName());
            if ($status === PaymentStatus::Succeeded && $order->delivery->status === DeliveryStatus::Delivered) {
                $this->setOrderStatus($order, OrderStatus::Completed);
            } elseif ($status === PaymentStatus::Succeeded && $order->status === OrderStatus::AwaitingPayment) {
                $this->setOrderStatus($order, OrderStatus::Confirmed);
            }
        }, 3);
    }

    /**
     * @param Order $order
     *
     * @return Order
     *
     * @throws ModelNotFoundException
     */
    private function lockedOrder(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param Order $order
     * @param ReservationStatus $desired
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     */
    private function reconcileStock(Order $order, ReservationStatus $desired, ?int $actorId): void
    {
        foreach ($order->items()->with('reservation')->orderBy('product_id')->get() as $item) {
            $reservation = $item->reservation;
            if ($reservation->status === $desired) {
                continue;
            }
            if ($reservation->status === ReservationStatus::Consumed) {
                $this->inventory->returnSale($reservation, $actorId);
            } elseif ($reservation->status === ReservationStatus::Active) {
                $this->inventory->release($reservation);
            }
            if ($desired !== ReservationStatus::Released) {
                $this->inventory->reserveAgain($reservation);
                if ($desired === ReservationStatus::Consumed) {
                    $this->inventory->consume($reservation, $actorId);
                }
            }
        }
    }

    /**
     * @param OrderDelivery $delivery
     * @param DeliveryStatus $status
     *
     * @return void
     *
     * @throws LogicException
     * @throws QueryException
     */
    private function setDeliveryStatus(OrderDelivery $delivery, DeliveryStatus $status): void
    {
        $handedOver = in_array($status, [DeliveryStatus::InTransit, DeliveryStatus::Delivered,
            DeliveryStatus::Failed], true) || ($status === DeliveryStatus::Returned && $delivery->handed_over_at !== null);
        $delivery->update([
            'status' => $status,
            'handed_over_at' => $handedOver ? ($delivery->handed_over_at ?? now()) : null,
            'delivered_at' => $status === DeliveryStatus::Delivered ? ($delivery->delivered_at ?? now()) : null,
        ]);
    }

    /**
     * @param Order $order
     * @param OrderStatus $status
     *
     * @return void
     *
     * @throws LogicException
     * @throws QueryException
     */
    private function setOrderStatus(Order $order, OrderStatus $status): void
    {
        $changed = $order->status !== $status;
        $expiresAt = $status === OrderStatus::AwaitingPayment && $order->payment_method === PaymentMethod::Online
            && !$this->hasActiveSuccess($order)
            ? now()->addMinutes(config('commerce.online_reservation_minutes')) : null;
        $order->update([
            'status' => $status,
            'expires_at' => $expiresAt,
            'cancelled_at' => $status === OrderStatus::Cancelled ? ($changed ? now() : $order->cancelled_at) : null,
            'completed_at' => $status === OrderStatus::Completed ? ($changed ? now() : $order->completed_at) : null,
        ]);
        foreach ($order->items()->with('reservation')->get() as $item) {
            if ($item->reservation->status === ReservationStatus::Active) {
                $item->reservation->update(['expires_at' => $expiresAt]);
            }
        }
    }

    /**
     * @param Order $order
     * @param OrderDelivery $delivery
     * @param ?DeliveryStatus $selectedStatus
     * @param ?int $actorId
     *
     * @return void
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     * @throws QueryException
     * @throws ValidationException
     */
    private function cancel(Order $order, OrderDelivery $delivery, ?DeliveryStatus $selectedStatus, ?int $actorId): void
    {
        $wasHandedOver = $delivery->handed_over_at !== null;
        $this->reconcileStock($order, ReservationStatus::Released, $actorId);
        $this->setDeliveryStatus($delivery, $selectedStatus ?? ($wasHandedOver
            ? DeliveryStatus::Returned : DeliveryStatus::Cancelled));
        $this->setOrderStatus($order, OrderStatus::Cancelled);
    }

    /**
     * @param Order $order
     *
     * @return bool
     *
     * @throws LogicException
     * @throws ModelNotFoundException
     */
    private function hasActiveSuccess(Order $order): bool
    {
        return $order->payment()->firstOrFail()->status === PaymentStatus::Succeeded;
    }

    /**
     * @param Order $order
     * @param ?int $actorId
     * @param string $description
     *
     * @return void
     *
     * @throws QueryException
     */
    private function logPaymentChange(Order $order, ?int $actorId, string $description): void
    {
        $order->paymentChanges()->create([
            'actor_id' => $actorId,
            'description' => $description,
            'created_at' => now(),
        ]);
    }

    /**
     * @param OrderDelivery $delivery
     * @param DeliveryMethod $method
     * @param bool $changed
     * @param array $data
     *
     * @return array
     *
     * @throws QueryException
     * @throws ValidationException
     */
    private function deliveryDetails(OrderDelivery $delivery, DeliveryMethod $method, bool $changed, array $data): array
    {
        $recipientName = $data['recipient_name'] ?? $delivery->recipient_name;
        $recipientPhone = $data['recipient_phone'] ?? $delivery->recipient_phone;
        if ($method === DeliveryMethod::Pickup) {
            $pointId = $data['pickup_point_id'] ?? ($changed ? null : $delivery->pickup_point_id);
            $point = PickupPoint::query()->whereKey($pointId)->where('is_active', true)->first();
            if (!$point && (!$delivery->pickup_point_id || (int) $delivery->pickup_point_id !== (int) $pointId)) {
                throw ValidationException::withMessages(['pickup_point_id' => 'Выберите доступный пункт выдачи.']);
            }
            return [
                'recipient_name' => $recipientName, 'recipient_phone' => $recipientPhone,
                'pickup_point_id' => $pointId,
                'address_snapshot' => $point?->address ?? $delivery->address_snapshot,
                'postal_code' => null, 'region' => null, 'city' => null, 'street' => null,
                'house' => null, 'apartment' => null,
            ];
        }

        $city = $data['city'] ?? ($changed ? null : $delivery->city);
        $street = $data['street'] ?? ($changed ? null : $delivery->street);
        $house = $data['house'] ?? ($changed ? null : $delivery->house);
        if (!$city || !$street || !$house) {
            throw ValidationException::withMessages(['city' => 'Укажите город, улицу и дом для курьерской доставки.']);
        }
        return [
            'recipient_name' => $recipientName, 'recipient_phone' => $recipientPhone,
            'pickup_point_id' => null, 'address_snapshot' => null,
            'postal_code' => $data['postal_code'] ?? ($changed ? null : $delivery->postal_code),
            'region' => $data['region'] ?? ($changed ? null : $delivery->region),
            'city' => $city, 'street' => $street, 'house' => $house,
            'apartment' => $data['apartment'] ?? ($changed ? null : $delivery->apartment),
        ];
    }

    /**
     * @param Order $order
     * @param OrderDelivery $delivery
     * @param DeliveryMethod $method
     * @param bool $changed
     * @param array $data
     *
     * @return string
     *
     * @throws InvalidArgumentException
     * @throws ValidationException
     */
    private function deliveryAmount(Order $order, OrderDelivery $delivery, DeliveryMethod $method, bool $changed, array $data): string
    {
        $raw = $data['delivery_amount'] ?? null;
        if ($raw === null || $raw === '') {
            $raw = $changed ? config('commerce.'.$method->value.'_delivery_amount') : $delivery->amount;
        }
        if ($raw === null || $raw === '') {
            throw ValidationException::withMessages(['delivery_amount' => 'Укажите стоимость доставки.']);
        }
        $kopeks = Money::toKopeks((string) $raw);
        if ($kopeks + Money::toKopeks($order->subtotal) > Money::MAX_KOPEKS) {
            throw ValidationException::withMessages(['delivery_amount' => 'Сумма заказа слишком велика.']);
        }
        return Money::fromKopeks($kopeks);
    }
}
