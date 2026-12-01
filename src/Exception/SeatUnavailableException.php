<?php

namespace App\Exception;

/** Une place demandée n'est plus libre, ou la retenue du client a expiré. */
final class SeatUnavailableException extends BusinessRuleException
{
}
