<?php

namespace App\Exception;

/**
 * Violation d'une règle métier (place indisponible, tarif interdit, annulation hors délai…).
 * Le message est rédigé pour pouvoir être montré à l'utilisateur.
 */
class BusinessRuleException extends \DomainException
{
}
