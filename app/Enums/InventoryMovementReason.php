<?php

namespace App\Enums;

enum InventoryMovementReason: string
{
    case Adjustment = 'adjustment';
    case Sale = 'sale';
    case Return = 'return';
}
