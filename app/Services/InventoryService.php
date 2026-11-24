<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Maintain available stock, reservations, and sale movements.
 */
class InventoryService
{
    /**
     * @param int $productId
     * @param int $delta
     * @param ?int $actorId
     *
     * @return InventoryBalance
     *
     * @throws ValidationException
     */
    public function adjust(int $productId, int $delta, ?int $actorId = null): InventoryBalance
    {
        return DB::transaction(function () use ($productId, $delta, $actorId) {
            $balance = InventoryBalance::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
            if ($balance->on_hand + $delta < $balance->reserved || $balance->on_hand + $delta < 0) {
                throw ValidationException::withMessages(['quantity' => 'Недостаточно свободного остатка.']);
            }
            $balance->increment('on_hand', $delta);
            InventoryMovement::create([
                'product_id' => $productId,
                'actor_user_id' => $actorId,
                'delta' => $delta,
                'reason' => 'adjustment',
                'idempotency_key' => 'adjustment:'.(string) Str::uuid(),
            ]);

            return $balance->refresh();
        });
    }

    /**
     * @param StockReservation $reservation
     *
     * @return void
     */
    public function release(StockReservation $reservation): void
    {
        if ($reservation->status !== ReservationStatus::Active) {
            return;
        }
        $balance = InventoryBalance::query()->whereKey($reservation->item->product_id)->lockForUpdate()->firstOrFail();
        $balance->decrement('reserved', $reservation->quantity);
        $reservation->update(['status' => ReservationStatus::Released, 'released_at' => now()]);
    }

    /**
     * @param StockReservation $reservation
     * @param ?int $actorId
     *
     * @return void
     */
    public function consume(StockReservation $reservation, ?int $actorId = null): void
    {
        if ($reservation->status !== ReservationStatus::Active) {
            return;
        }
        $item = $reservation->item;
        $balance = InventoryBalance::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
        $balance->decrement('reserved', $reservation->quantity);
        $balance->decrement('on_hand', $reservation->quantity);
        $reservation->update(['status' => ReservationStatus::Consumed, 'consumed_at' => now()]);
        InventoryMovement::create([
            'product_id' => $item->product_id,
            'order_item_id' => $item->id,
            'delta' => -$reservation->quantity,
            'actor_user_id' => $actorId,
            'reason' => 'sale',
            'idempotency_key' => 'sale:'.(string) Str::uuid(),
        ]);
    }

    /**
     * @param StockReservation $reservation
     *
     * @return void
     *
     * @throws ValidationException
     */
    public function reserveAgain(StockReservation $reservation): void
    {
        if ($reservation->status === ReservationStatus::Active) {
            return;
        }
        if ($reservation->status !== ReservationStatus::Released || !$reservation->item->product_id) {
            throw ValidationException::withMessages(['stock' => 'Невозможно восстановить резерв товара.']);
        }

        $balance = InventoryBalance::query()->whereKey($reservation->item->product_id)->lockForUpdate()->firstOrFail();
        if ($balance->on_hand - $balance->reserved < $reservation->quantity) {
            throw ValidationException::withMessages(['stock' => 'Недостаточно свободного остатка для возврата заказа в работу.']);
        }
        $balance->increment('reserved', $reservation->quantity);
        $reservation->update(['status' => ReservationStatus::Active, 'released_at' => null, 'consumed_at' => null]);
    }

    /**
     * @param StockReservation $reservation
     * @param ?int $actorId
     *
     * @return void
     */
    public function returnSale(StockReservation $reservation, ?int $actorId = null): void
    {
        if ($reservation->status !== ReservationStatus::Consumed) {
            return;
        }
        $item = $reservation->item;
        $balance = InventoryBalance::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
        $lastMovement = InventoryMovement::query()->where('order_item_id', $item->id)
            ->whereIn('reason', ['sale', 'return'])->latest('id')->value('reason');
        if ($lastMovement === 'return') {
            $reservation->update(['status' => ReservationStatus::Released, 'released_at' => now()]);
            return;
        }
        $balance->increment('on_hand', $reservation->quantity);
        InventoryMovement::create([
            'product_id' => $item->product_id,
            'order_item_id' => $item->id,
            'actor_user_id' => $actorId,
            'delta' => $reservation->quantity,
            'reason' => 'return',
            'idempotency_key' => 'return:'.(string) Str::uuid(),
        ]);
        $reservation->update(['status' => ReservationStatus::Released, 'released_at' => now()]);
    }
}
