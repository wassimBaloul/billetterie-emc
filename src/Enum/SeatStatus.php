<?php

namespace App\Enum;

enum SeatStatus: string
{
    case Free = 'free';
    case Held = 'held';
    case Sold = 'sold';
}
