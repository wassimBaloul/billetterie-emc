<?php

namespace App\Enum;

enum EventType: string
{
    case Concert = 'concert';
    case Theatre = 'theatre';
    case Conference = 'conference';
}
