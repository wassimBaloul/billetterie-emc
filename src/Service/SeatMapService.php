<?php

namespace App\Service;

use App\Entity\Performance;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Lecture de l'état des places d'une représentation, pour l'affichage du plan de salle.
 *
 * États affichés : free (libre), held (retenue par un autre), mine (retenue par ce client),
 * sold (vendue). Une retenue expirée compte déjà comme libre, comme dans SeatHoldService.
 */
final class SeatMapService
{
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<array{id:int,name:string,standing:bool,priceCents:?int,free:int,total:int,mine:int,minX:?int,minY:?int,seats:list<array{id:int,label:string,x:?int,y:?int,state:string}>}>
     */
    public function zones(Performance $performance, string $holdToken): array
    {
        $now = $this->now();
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.id AS seat_id, s.row_label, s.number, s.x, s.y,
                    z.id AS zone_id, z.name AS zone_name, z.standing,
                    ps.status, ps.hold_token, ps.hold_expires_at
             FROM performance_seat ps
             INNER JOIN seat s ON s.id = ps.seat_id
             INNER JOIN zone z ON z.id = s.zone_id
             WHERE ps.performance_id = :performance
             ORDER BY z.position, s.row_label, s.number',
            ['performance' => $performance->getId()]
        );
        $prices = $this->db->fetchAllKeyValue(
            'SELECT pr.zone_id, pr.amount_cents
             FROM price_rule pr INNER JOIN tariff t ON t.id = pr.tariff_id
             WHERE pr.performance_id = :performance AND t.code = :full',
            ['performance' => $performance->getId(), 'full' => 'full']
        );

        $zones = [];
        foreach ($rows as $r) {
            $zoneId = (int) $r['zone_id'];
            $zones[$zoneId] ??= [
                'id' => $zoneId,
                'name' => (string) $r['zone_name'],
                'standing' => (bool) $r['standing'],
                'priceCents' => isset($prices[$zoneId]) ? (int) $prices[$zoneId] : null,
                'free' => 0,
                'total' => 0,
                'mine' => 0,
                'minX' => null,
                'minY' => null,
                'seats' => [],
            ];

            $state = self::stateOf((string) $r['status'], $r['hold_token'], $r['hold_expires_at'], $holdToken, $now);
            ++$zones[$zoneId]['total'];
            if ('free' === $state) {
                ++$zones[$zoneId]['free'];
            } elseif ('mine' === $state) {
                ++$zones[$zoneId]['mine'];
            }

            // Une zone debout n'a pas de places individuelles à dessiner : on ne garde que les compteurs.
            if ($zones[$zoneId]['standing']) {
                continue;
            }
            $x = null === $r['x'] ? null : (int) $r['x'];
            $y = null === $r['y'] ? null : (int) $r['y'];
            $zones[$zoneId]['seats'][] = [
                'id' => (int) $r['seat_id'],
                'label' => $r['row_label'].$r['number'],
                'x' => $x,
                'y' => $y,
                'state' => $state,
            ];
            if (null !== $x && (null === $zones[$zoneId]['minX'] || $x < $zones[$zoneId]['minX'])) {
                $zones[$zoneId]['minX'] = $x;
            }
            if (null !== $y && (null === $zones[$zoneId]['minY'] || $y < $zones[$zoneId]['minY'])) {
                $zones[$zoneId]['minY'] = $y;
            }
        }

        return array_values($zones);
    }

    /**
     * Places actuellement retenues (et non expirées) par ce client pour cette représentation.
     *
     * @return list<array{seatId:int,label:string,zoneId:int,zoneName:string,standing:bool,expiresAt:\DateTimeImmutable}>
     */
    public function heldBy(Performance $performance, string $holdToken): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.id AS seat_id, s.row_label, s.number, z.id AS zone_id, z.name AS zone_name,
                    z.standing, ps.hold_expires_at
             FROM performance_seat ps
             INNER JOIN seat s ON s.id = ps.seat_id
             INNER JOIN zone z ON z.id = s.zone_id
             WHERE ps.performance_id = :performance
               AND ps.status = :held
               AND ps.hold_token = :token
               AND ps.hold_expires_at >= :now
             ORDER BY z.position, s.row_label, s.number',
            [
                'performance' => $performance->getId(),
                'held' => 'held',
                'token' => $holdToken,
                'now' => $this->now(),
            ]
        );

        $timezone = $this->clock->now()->getTimezone();
        $held = [];
        foreach ($rows as $r) {
            $standing = (bool) $r['standing'];
            $held[] = [
                'seatId' => (int) $r['seat_id'],
                'label' => $standing ? 'Place debout' : $r['row_label'].$r['number'],
                'zoneId' => (int) $r['zone_id'],
                'zoneName' => (string) $r['zone_name'],
                'standing' => $standing,
                'expiresAt' => new \DateTimeImmutable((string) $r['hold_expires_at'], $timezone),
            ];
        }

        return $held;
    }

    /**
     * Identifiants de places libres d'une zone (pour la zone debout, où le client choisit
     * une quantité et non une place précise).
     *
     * @return list<int>
     */
    public function freeSeatIdsInZone(Performance $performance, int $zoneId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        $ids = $this->db->fetchFirstColumn(
            sprintf(
                'SELECT s.id
                 FROM performance_seat ps INNER JOIN seat s ON s.id = ps.seat_id
                 WHERE ps.performance_id = :performance AND s.zone_id = :zone
                   AND (ps.status = :free OR (ps.status = :held AND ps.hold_expires_at < :now))
                 ORDER BY s.id
                 LIMIT %d',
                $limit
            ),
            [
                'performance' => $performance->getId(),
                'zone' => $zoneId,
                'free' => 'free',
                'held' => 'held',
                'now' => $this->now(),
            ]
        );

        return array_map('intval', $ids);
    }

    /**
     * Nombre de places libres par représentation (catalogue).
     *
     * @return array<int,int> identifiant de représentation => places libres
     */
    public function freeCounts(): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT performance_id, COUNT(*)
             FROM performance_seat
             WHERE status = :free OR (status = :held AND hold_expires_at < :now)
             GROUP BY performance_id',
            ['free' => 'free', 'held' => 'held', 'now' => $this->now()]
        );

        return array_map('intval', $rows);
    }

    private function now(): string
    {
        return $this->clock->now()->format(self::DATE_FORMAT);
    }

    private static function stateOf(string $status, ?string $holdToken, ?string $expiresAt, string $mine, string $now): string
    {
        if ('sold' === $status) {
            return 'sold';
        }
        if ('held' === $status && null !== $expiresAt && $expiresAt >= $now) {
            return $holdToken === $mine ? 'mine' : 'held';
        }

        return 'free';
    }
}
