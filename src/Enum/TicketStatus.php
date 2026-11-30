<?php

namespace App\Enum;

enum TicketStatus: string
{
    case Valid = 'valid';
    case Cancelled = 'cancelled';
    case Used = 'used';
}
