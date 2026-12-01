<?php

namespace App\Service;

use App\Entity\Tariff;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Qui a le droit de vendre quel tarif (règle R9). Le contrôle est fait côté serveur :
 * masquer un bouton dans l'interface ne protège rien.
 */
final class TariffPolicy
{
    public function __construct(private readonly RoleHierarchyInterface $roleHierarchy)
    {
    }

    /** Guichetier ou administrateur (l'administrateur hérite du rôle guichet). */
    public function isStaff(?User $user): bool
    {
        return null !== $user
            && \in_array('ROLE_BOX_OFFICE', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true);
    }

    /**
     * @param int         $quantity nombre de billets de ce tarif dans la commande
     * @param string|null $motive   motif de la vente, obligatoire pour un tarif réservé au personnel
     */
    public function assertCanSell(Tariff $tariff, ?User $seller, int $quantity, ?string $motive = null): void
    {
        if ($tariff->isStaffOnly()) {
            if (!$this->isStaff($seller)) {
                throw new BusinessRuleException(sprintf(
                    'Le tarif « %s » est réservé au guichet et à l\'administration.',
                    $tariff->getLabel()
                ));
            }
            if (null === $motive || '' === trim($motive)) {
                throw new BusinessRuleException(sprintf('Un motif est obligatoire pour le tarif « %s ».', $tariff->getLabel()));
            }
        }

        $threshold = $tariff->getGroupThreshold();
        if (null !== $threshold && $quantity < $threshold) {
            throw new BusinessRuleException(sprintf(
                'Le tarif « %s » exige au moins %d billets dans la commande.',
                $tariff->getLabel(),
                $threshold
            ));
        }
    }
}
