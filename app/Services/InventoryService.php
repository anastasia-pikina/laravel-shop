<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\StockReservation;
use App\Enums\InventoryMovementReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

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
                throw ValidationException::withMessages(['quantity' => __('inventory.errors.insufficient_stock')]);
            }

            if (! $balance->increment('on_hand', $delta)) {
                throw new RuntimeException(__('inventory.errors.adjust'));
            }

            $movement = InventoryMovement::create([
                'product_id' => $productId,
                'actor_user_id' => $actorId,
                'delta' => $delta,
                'reason' => InventoryMovementReason::Adjustment,
            ]);

            if (! $movement->exists) {
                throw new RuntimeException(__('inventory.errors.movement_create'));
            }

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
        DB::transaction(function () use ($reservation) {
            $reservation = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status !== ReservationStatus::Active) {
                return;
            }

            $balance = InventoryBalance::query()
                ->whereKey($reservation->item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($balance->reserved < $reservation->quantity) {
                throw new RuntimeException(
                    __('inventory.errors.invalid_reserved_quantity')
                );
            }

            if (!$balance->decrement('reserved', $reservation->quantity)) {
                throw new RuntimeException(__('inventory.errors.release'));
            }

            if (!$reservation->update([
                'status' => ReservationStatus::Released,
                'released_at' => now(),
            ])) {
                throw new RuntimeException(__('inventory.errors.release'));
            }
        });
    }

    /**
     * @param StockReservation $reservation
     * @param ?int $actorId
     *
     * @return void
     */
    public function consume(
        StockReservation $reservation,
        ?int $actorId = null
    ): void {
        DB::transaction(function () use ($reservation, $actorId) {
            $reservation = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status !== ReservationStatus::Active) {
                return;
            }

            $item = $reservation->item;

            $balance = InventoryBalance::query()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($balance->reserved < $reservation->quantity) {
                throw new RuntimeException(
                    __('inventory.errors.invalid_reserved_quantity')
                );
            }

            if ($balance->on_hand < $reservation->quantity) {
                throw new RuntimeException(
                    __('inventory.errors.invalid_stock_quantity')
                );
            }

            if (!$balance->decrement('reserved', $reservation->quantity)) {
                throw new RuntimeException(__('inventory.errors.consume'));
            }

            if (!$balance->decrement('on_hand', $reservation->quantity)) {
                throw new RuntimeException(__('inventory.errors.consume'));
            }

            if (!$reservation->update([
                'status' => ReservationStatus::Consumed,
                'consumed_at' => now(),
            ])) {
                throw new RuntimeException(__('inventory.errors.consume'));
            }

            $movement = InventoryMovement::create([
                'product_id' => $item->product_id,
                'order_item_id' => $item->id,
                'delta' => -$reservation->quantity,
                'actor_user_id' => $actorId,
                'reason' => InventoryMovementReason::Sale,
            ]);

            if (!$movement->exists) {
                throw new RuntimeException(__('inventory.errors.movement_create'));
            }
        });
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
        DB::transaction(function () use ($reservation) {
            $reservation = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status === ReservationStatus::Active) {
                return;
            }

            if ($reservation->status !== ReservationStatus::Released
                || !$reservation->item->product_id) {
                throw ValidationException::withMessages([
                    'stock' => __('inventory.errors.reserve_again_not_allowed'),
                ]);
            }

            $balance = InventoryBalance::query()
                ->whereKey($reservation->item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($balance->on_hand - $balance->reserved < $reservation->quantity) {
                throw ValidationException::withMessages([
                    'stock' => __('inventory.errors.reserve_again_insufficient_stock'),
                ]);
            }

            if (!$balance->increment('reserved', $reservation->quantity)) {
                throw new RuntimeException(__('inventory.errors.reserve_again'));
            }

            if (!$reservation->update([
                'status' => ReservationStatus::Active,
                'released_at' => null,
                'consumed_at' => null,
            ])) {
                throw new RuntimeException(__('inventory.errors.reserve_again'));
            }
        });
    }

    /**
     * @param StockReservation $reservation
     * @param ?int $actorId
     *
     * @return void
     */
    public function returnSale(
        StockReservation $reservation,
        ?int $actorId = null
    ): void {
        DB::transaction(function () use ($reservation, $actorId) {
            $reservation = StockReservation::query()
                ->whereKey($reservation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status !== ReservationStatus::Consumed) {
                return;
            }

            $item = $reservation->item;

            $balance = InventoryBalance::query()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$balance->increment('on_hand', $reservation->quantity)) {
                throw new RuntimeException(__('inventory.errors.return_sale'));
            }

            $movement = InventoryMovement::create([
                'product_id' => $item->product_id,
                'order_item_id' => $item->id,
                'actor_user_id' => $actorId,
                'delta' => $reservation->quantity,
                'reason' => InventoryMovementReason::Return,
            ]);

            if (!$movement->exists) {
                throw new RuntimeException(__('inventory.errors.movement_create'));
            }

            if (!$reservation->update([
                'status' => ReservationStatus::Released,
                'released_at' => now(),
            ])) {
                throw new RuntimeException(__('inventory.errors.return_sale'));
            }
        });
    }
}
