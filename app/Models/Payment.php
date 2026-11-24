<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Models\Concerns\HasCatalogStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The current payment state of one order.
 */
class Payment extends Model
{
    use HasCatalogStatus;

    protected $guarded = [];

    /**
     * @return string
     */
    protected static function statusEnumClass(): string
    {
        return PaymentStatus::class;
    }

    /**
     * @return array
     */
    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo
     */
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
}
