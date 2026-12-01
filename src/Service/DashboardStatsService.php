<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Chiffres du tableau de bord : remplissage et recettes.
 *
 * Définitions, identiques partout :
 * - place vendue : ligne performance_seat au statut « sold » ;
 * - recette : somme du prix figé des billets valides ou déjà utilisés. Un billet annulé
 *   (commande remboursée) ne compte plus, donc une annulation fait baisser les recettes ;
 * - taux de remplissage : places vendues / places de la représentation, en pourcentage.
 */
final class DashboardStatsService
{
    private const COUNTED_TICKETS = "t.status IN ('valid', 'used')";

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array{revenueCents:int, tickets:int, paidOrders:int, refundedCents:int} */
    public function totals(): array
    {
        $sales = $this->db->fetchAssociative(
            'SELECT COUNT(*) AS tickets, COALESCE(SUM(t.price_cents), 0) AS revenue
             FROM ticket t WHERE '.self::COUNTED_TICKETS
        );

        return [
            'revenueCents' => (int) $sales['revenue'],
            'tickets' => (int) $sales['tickets'],
            'paidOrders' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM orders WHERE status = 'paid'"),
            'refundedCents' => (int) $this->db->fetchOne("SELECT COALESCE(SUM(amount_cents), 0) FROM refund WHERE status = 'done'"),
        ];
    }

    /**
     * Une ligne par représentation, de la plus proche à la plus lointaine.
     *
     * @return list<array{id:int, title:string, startsAt:string, status:string, total:int, sold:int, fillRate:float, revenueCents:int}>
     */
    public function performances(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT p.id, e.title, p.starts_at, p.status,
                    COUNT(ps.id) AS total,
                    COALESCE(SUM(ps.status = 'sold'), 0) AS sold
             FROM performance p
             INNER JOIN event e ON e.id = p.event_id
             LEFT JOIN performance_seat ps ON ps.performance_id = p.id
             GROUP BY p.id, e.title, p.starts_at, p.status
             ORDER BY p.starts_at"
        );
        $revenue = $this->db->fetchAllKeyValue(
            'SELECT ps.performance_id, SUM(t.price_cents)
             FROM ticket t INNER JOIN performance_seat ps ON ps.id = t.performance_seat_id
             WHERE '.self::COUNTED_TICKETS.'
             GROUP BY ps.performance_id'
        );

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'id' => (int) $r['id'],
                'title' => (string) $r['title'],
                'startsAt' => (string) $r['starts_at'],
                'status' => (string) $r['status'],
                'total' => (int) $r['total'],
                'sold' => (int) $r['sold'],
                'fillRate' => self::rate((int) $r['sold'], (int) $r['total']),
                'revenueCents' => (int) ($revenue[$r['id']] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Remplissage et recettes d'une représentation, zone par zone.
     *
     * @return list<array{zone:string, standing:bool, total:int, sold:int, fillRate:float, revenueCents:int}>
     */
    public function zones(int $performanceId): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT z.id, z.name, z.standing,
                    COUNT(ps.id) AS total,
                    COALESCE(SUM(ps.status = 'sold'), 0) AS sold
             FROM performance_seat ps
             INNER JOIN seat s ON s.id = ps.seat_id
             INNER JOIN zone z ON z.id = s.zone_id
             WHERE ps.performance_id = :performance
             GROUP BY z.id, z.name, z.standing, z.position
             ORDER BY z.position",
            ['performance' => $performanceId]
        );
        $revenue = $this->db->fetchAllKeyValue(
            'SELECT s.zone_id, SUM(t.price_cents)
             FROM ticket t
             INNER JOIN performance_seat ps ON ps.id = t.performance_seat_id
             INNER JOIN seat s ON s.id = ps.seat_id
             WHERE ps.performance_id = :performance AND '.self::COUNTED_TICKETS.'
             GROUP BY s.zone_id',
            ['performance' => $performanceId]
        );

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'zone' => (string) $r['name'],
                'standing' => (bool) $r['standing'],
                'total' => (int) $r['total'],
                'sold' => (int) $r['sold'],
                'fillRate' => self::rate((int) $r['sold'], (int) $r['total']),
                'revenueCents' => (int) ($revenue[$r['id']] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Recettes par tarif, pour une représentation ou pour toutes si $performanceId est null.
     * Les tarifs qui n'ont rien vendu n'apparaissent pas.
     *
     * @return list<array{tariff:string, tickets:int, revenueCents:int}>
     */
    public function tariffs(?int $performanceId = null): array
    {
        $sql = 'SELECT ta.label, COUNT(t.id) AS tickets, COALESCE(SUM(t.price_cents), 0) AS revenue
                FROM ticket t
                INNER JOIN tariff ta ON ta.id = t.tariff_id
                INNER JOIN performance_seat ps ON ps.id = t.performance_seat_id
                WHERE '.self::COUNTED_TICKETS;
        $params = [];
        if (null !== $performanceId) {
            $sql .= ' AND ps.performance_id = :performance';
            $params['performance'] = $performanceId;
        }
        $sql .= ' GROUP BY ta.id, ta.label ORDER BY revenue DESC, ta.label';

        return array_map(static fn (array $r): array => [
            'tariff' => (string) $r['label'],
            'tickets' => (int) $r['tickets'],
            'revenueCents' => (int) $r['revenue'],
        ], $this->db->fetchAllAssociative($sql, $params));
    }

    /**
     * Ventes par canal (en ligne ou guichet).
     *
     * @return list<array{channel:string, tickets:int, revenueCents:int}>
     */
    public function channels(): array
    {
        return array_map(static fn (array $r): array => [
            'channel' => (string) $r['channel'],
            'tickets' => (int) $r['tickets'],
            'revenueCents' => (int) $r['revenue'],
        ], $this->db->fetchAllAssociative(
            'SELECT o.channel, COUNT(t.id) AS tickets, COALESCE(SUM(t.price_cents), 0) AS revenue
             FROM ticket t INNER JOIN orders o ON o.id = t.order_id
             WHERE '.self::COUNTED_TICKETS.'
             GROUP BY o.channel ORDER BY o.channel'
        ));
    }

    private static function rate(int $sold, int $total): float
    {
        return $total > 0 ? round($sold / $total * 100, 1) : 0.0;
    }
}
