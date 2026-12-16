<?php

namespace App\Models;

use App\Enums\InventoryMovementReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class InventoryMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reason' => InventoryMovementReason::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InventoryMovement $movement) {
            if ($movement->idempotency_key === null) {
                $movement->idempotency_key =
                    $movement->reason->value.':'.Str::uuid();
            }
        });
    }
}
