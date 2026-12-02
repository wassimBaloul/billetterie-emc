<?php

namespace App\Service\Sheets;

use App\Service\DashboardStatsService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Construit le contenu des deux onglets destinés à la direction.
 *
 * - « Ventes » : une ligne par billet, y compris les billets annulés (statut visible) ;
 * - « Synthèse » : remplissage et recettes par représentation, avec les mêmes définitions que le tableau de bord.
 *
 * Aucune donnée personnelle (nom, e-mail) n'est exportée : la direction a besoin de chiffres, pas d'identités.
 */
final class SalesSheetExporter
{
    public const TAB_SALES = 'Ventes';
    public const TAB_SUMMARY = 'Synthèse';

    private const CHANNELS = ['online' => 'En ligne', 'box_office' => 'Guichet'];
    private const ORDER_STATUS = ['pending' => 'en attente', 'paid' => 'payée', 'cancelled' => 'annulée', 'refunded' => 'remboursée', 'expired' => 'expirée'];
    private const TICKET_STATUS = ['valid' => 'valide', 'used' => 'utilisé', 'cancelled' => 'annulé'];
    private const PERFORMANCE_STATUS = ['scheduled' => 'programmée', 'on_sale' => 'en vente', 'cancelled' => 'annulée', 'done' => 'terminée'];

    public function __construct(
        private readonly Connection $db,
        private readonly DashboardStatsService $stats,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<list<string|int|float>> */
    public function salesRows(): array
    {
        $rows = [['Billet', 'Commande', 'Date de la commande', 'Canal', 'Statut commande', 'Spectacle', 'Représentation', 'Zone', 'Place', 'Tarif', 'Prix (MAD)', 'Statut billet']];

        $tickets = $this->db->fetchAllAssociative(
            'SELECT t.id AS ticket_id, o.id AS order_id, o.created_at, o.channel, o.status AS order_status,
                    e.title, p.starts_at, z.name AS zone, z.standing, s.row_label, s.number, ta.label AS tariff,
                    t.price_cents, t.status AS ticket_status
             FROM ticket t
             INNER JOIN orders o ON o.id = t.order_id
             INNER JOIN performance_seat ps ON ps.id = t.performance_seat_id
             INNER JOIN performance p ON p.id = ps.performance_id
             INNER JOIN event e ON e.id = p.event_id
             INNER JOIN seat s ON s.id = ps.seat_id
             INNER JOIN zone z ON z.id = s.zone_id
             INNER JOIN tariff ta ON ta.id = t.tariff_id
             ORDER BY o.id, t.id'
        );
        foreach ($tickets as $t) {
            $rows[] = [
                (int) $t['ticket_id'],
                (int) $t['order_id'],
                self::date((string) $t['created_at']),
                self::CHANNELS[$t['channel']] ?? (string) $t['channel'],
                self::ORDER_STATUS[$t['order_status']] ?? (string) $t['order_status'],
                (string) $t['title'],
                self::date((string) $t['starts_at']),
                (string) $t['zone'],
                $t['standing'] ? 'Place debout' : $t['row_label'].$t['number'],
                (string) $t['tariff'],
                (int) $t['price_cents'] / 100,
                self::TICKET_STATUS[$t['ticket_status']] ?? (string) $t['ticket_status'],
            ];
        }

        return $rows;
    }

    /** @return list<list<string|int|float>> */
    public function summaryRows(): array
    {
        $totals = $this->stats->totals();
        $rows = [
            ['Dernière mise à jour', $this->clock->now()->format('d/m/Y H:i:s')],
            ['Recettes totales (MAD)', $totals['revenueCents'] / 100, 'Billets valides ou utilisés'],
            ['Billets vendus', $totals['tickets']],
            ['Remboursé (MAD)', $totals['refundedCents'] / 100, 'Déjà déduit des recettes'],
            [],
            ['Spectacle', 'Représentation', 'Statut', 'Places vendues', 'Places totales', 'Remplissage (%)', 'Recettes (MAD)'],
        ];
        foreach ($this->stats->performances() as $p) {
            $rows[] = [
                $p['title'],
                self::date($p['startsAt']),
                self::PERFORMANCE_STATUS[$p['status']] ?? $p['status'],
                $p['sold'],
                $p['total'],
                $p['fillRate'],
                $p['revenueCents'] / 100,
            ];
        }

        return $rows;
    }

    private static function date(string $sql): string
    {
        return (new \DateTimeImmutable($sql))->format('d/m/Y H:i');
    }
}
