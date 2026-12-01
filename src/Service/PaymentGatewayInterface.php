<?php

namespace App\Service;

/** Frontière avec le paiement : seule cette interface est à remplacer pour brancher un vrai prestataire. */
interface PaymentGatewayInterface
{
    /**
     * @param string $reference référence unique de la tentative, utilisable comme clé d'idempotence
     *
     * @return bool true si le paiement est accepté
     */
    public function charge(int $amountCents, string $reference): bool;
}
