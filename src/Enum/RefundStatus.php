<?php

namespace App\Enum;

enum RefundStatus: string
{
    case Done = 'done';
    case Failed = 'failed';
}
