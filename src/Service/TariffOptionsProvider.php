<?php

namespace App\Service;

use App\Entity\Performance;
use App\Entity\PriceRule;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tarifs proposés pour une représentation, par zone.
 *
 * En ligne, les tarifs réservés au personnel (invitation) ne sont jamais proposés ; au guichet, ils le sont.
 * Dans les deux cas, le serveur refuse de toute façon une vente non autorisée (TariffPolicy).
 */
final class TariffOptionsProvider
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<int, array<int, array{tariff: \App\Entity\Tariff, cents: int}>> zone => tarif => option */
    public function forPerformance(Performance $performance, bool $includeStaffOnly): array
    {
        /** @var list<PriceRule> $rules */
        $rules = $this->em->createQuery(
            'SELECT pr, t, z FROM '.PriceRule::class.' pr JOIN pr.tariff t JOIN pr.zone z
             WHERE pr.performance = :performance ORDER BY t.id'
        )->setParameter('performance', $performance)->getResult();

        $options = [];
        foreach ($rules as $rule) {
            if (!$includeStaffOnly && $rule->getTariff()->isStaffOnly()) {
                continue;
            }
            $options[$rule->getZone()->getId()][$rule->getTariff()->getId()] = [
                'tariff' => $rule->getTariff(),
                'cents' => $rule->getAmountCents(),
            ];
        }

        return $options;
    }
}
