<?php

namespace App\Enums;

/**
 * Order states used by checkout and the dashboard.
 */
enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return bool
     */
    public function allowsDeliveryUpdate(): bool
    {
        return in_array($this, [self::Confirmed, self::Processing], true);
    }

    /**
     * @return bool
     */
    public function allowsCancellation(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::Confirmed, self::Processing], true);
    }
}
