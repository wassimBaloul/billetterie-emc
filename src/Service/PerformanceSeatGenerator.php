<?php

namespace App\Service;

use App\Entity\Performance;
use Doctrine\DBAL\Connection;

/**
 * Crée une ligne PerformanceSeat « libre » pour chaque place du plan de salle
 * d'une représentation. Idempotent : la contrainte unique (représentation, place)
 * + INSERT IGNORE permettent de relancer sans doublon.
 */
class PerformanceSeatGenerator
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function generate(Performance $performance): int
    {
        if (null === $performance->getId()) {
            throw new \LogicException('La représentation doit être enregistrée avant de générer ses places.');
        }

        return (int) $this->connection->executeStatement(
            'INSERT IGNORE INTO performance_seat (performance_id, seat_id, status)
             SELECT :performance, s.id, :status
             FROM seat s
             INNER JOIN zone z ON z.id = s.zone_id
             WHERE z.seating_plan_id = :plan',
            [
                'performance' => $performance->getId(),
                'plan' => $performance->getSeatingPlan()->getId(),
                'status' => 'free',
            ]
        );
    }
}
