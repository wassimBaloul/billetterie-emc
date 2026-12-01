<?php

namespace App\Service;

/**
 * Paiement simulé : il réussit toujours, sauf si failNext() a été appelé juste avant.
 * L'écran de paiement de démonstration (niveau 3) s'en sert pour simuler un échec.
 */
final class SimulatedPaymentGateway implements PaymentGatewayInterface
{
    private bool $failNext = false;

    public function failNext(): void
    {
        $this->failNext = true;
    }

    public function charge(int $amountCents, string $reference): bool
    {
        if ($this->failNext) {
            $this->failNext = false;

            return false;
        }

        return true;
    }
}
