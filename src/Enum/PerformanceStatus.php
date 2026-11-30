<?php

namespace App\Enum;

enum PerformanceStatus: string
{
    case Scheduled = 'scheduled';
    case OnSale = 'on_sale';
    case Cancelled = 'cancelled';
    case Done = 'done';
}
