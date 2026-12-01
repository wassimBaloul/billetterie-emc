<?php

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\Tariff;
use App\Enum\OrderChannel;
use App\Service\DashboardStatsService;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Scenario;

/** Les chiffres du tableau de bord doivent coller aux ventes réelles, remboursements compris. */
final class DashboardStatsServiceTest extends DatabaseTestCase
{
    private function stats(): DashboardStatsService
    {
        return new DashboardStatsService($this->db);
    }

    /** @param array<int, string> $plan position de la place => code du tarif */
    private function boxOfficeOrder(Scenario $s, array $plan, string $token, ?string $note = null): Order
    {
        $this->holds()->hold($s->performance, array_map(fn (int $i): int => $s->seatId($i), array_keys($plan)), $token);

        return $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, $plan),
            $token,
            OrderChannel::BoxOffice,
            null,
            $s->boxOffice,
            $note,
        );
    }

    /**
     * Quatre commandes sur une salle de 6 places :
     * A (en ligne) plein + réduit = 16 000 ; B (en ligne) plein = 10 000, puis remboursée ;
     * C (guichet) invitation = 0 ; D (guichet) plein = 10 000.
     */
    private function sellFourOrders(Scenario $s): void
    {
        $this->payOrder($s, [0 => Tariff::FULL, 1 => Tariff::REDUCED], $s->client, 'jeton-A');
        $orderB = $this->payOrder($s, [2 => Tariff::FULL], $s->otherClient, 'jeton-B');
        $this->boxOfficeOrder($s, [3 => Tariff::INVITATION], 'jeton-C', 'Presse');
        $this->boxOfficeOrder($s, [4 => Tariff::FULL], 'jeton-D');

        $this->refundService()->cancelByCustomer($orderB, $s->otherClient);
    }

    public function testTotalsIgnoreRefundedTickets(): void
    {
        $this->sellFourOrders($this->createScenario());

        self::assertSame(
            ['revenueCents' => 26000, 'tickets' => 4, 'paidOrders' => 3, 'refundedCents' => 10000],
            $this->stats()->totals(),
        );
    }

    public function testFillRateCountsSoldSeatsOnly(): void
    {
        $s = $this->createScenario();
        $this->sellFourOrders($s);

        $rows = $this->stats()->performances();

        self::assertCount(1, $rows);
        self::assertSame($s->performance->getId(), $rows[0]['id']);
        self::assertSame(6, $rows[0]['total']);
        // 4 places vendues : la place de la commande remboursée est redevenue libre.
        self::assertSame(4, $rows[0]['sold']);
        self::assertSame(66.7, $rows[0]['fillRate']);
        self::assertSame(26000, $rows[0]['revenueCents']);
        self::assertSame('Spectacle de test', $rows[0]['title']);
    }

    public function testHeldSeatsAreNotCountedAsSold(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'jeton-A');

        $rows = $this->stats()->performances();

        self::assertSame(0, $rows[0]['sold']);
        self::assertSame(0.0, $rows[0]['fillRate']);
    }

    public function testZonesBreakdown(): void
    {
        $s = $this->createScenario();
        $this->sellFourOrders($s);

        $zones = $this->stats()->zones($s->performance->getId());

        self::assertSame(
            [['zone' => 'Orchestre', 'standing' => false, 'total' => 6, 'sold' => 4, 'fillRate' => 66.7, 'revenueCents' => 26000]],
            $zones,
        );
    }

    public function testTariffRevenueForOnePerformanceAndForAll(): void
    {
        $s = $this->createScenario();
        $this->sellFourOrders($s);

        $expected = [
            ['tariff' => 'Plein tarif', 'tickets' => 2, 'revenueCents' => 20000],
            ['tariff' => 'Tarif réduit', 'tickets' => 1, 'revenueCents' => 6000],
            ['tariff' => 'Invitation', 'tickets' => 1, 'revenueCents' => 0],
        ];

        self::assertSame($expected, $this->stats()->tariffs($s->performance->getId()));
        self::assertSame($expected, $this->stats()->tariffs());
    }

    public function testSalesByChannel(): void
    {
        $this->sellFourOrders($this->createScenario());

        self::assertSame(
            [
                ['channel' => 'box_office', 'tickets' => 2, 'revenueCents' => 10000],
                ['channel' => 'online', 'tickets' => 2, 'revenueCents' => 16000],
            ],
            $this->stats()->channels(),
        );
    }

    public function testEmptyDatabaseGivesZeros(): void
    {
        self::assertSame(
            ['revenueCents' => 0, 'tickets' => 0, 'paidOrders' => 0, 'refundedCents' => 0],
            $this->stats()->totals(),
        );
        self::assertSame([], $this->stats()->performances());
        self::assertSame([], $this->stats()->tariffs());
        self::assertSame([], $this->stats()->channels());
    }
}
