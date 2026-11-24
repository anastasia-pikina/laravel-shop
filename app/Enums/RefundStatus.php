<?php

namespace App\Enums;

/**
 * States of an initiated payment refund.
 */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Cancelled = 'cancelled';
}
