<?php

namespace App\Tests\Service;

use App\Service\SeatMapService;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Clock\NativeClock;

/** Ce que voit chaque client sur le plan de salle : libre, retenue par un autre, à moi, vendue. */
final class SeatMapServiceTest extends DatabaseTestCase
{
    private function map(): SeatMapService
    {
        return new SeatMapService($this->db, new NativeClock());
    }

    /** @return array<int, string> état de chaque place de la première zone, par identifiant de place */
    private function states(SeatMapService $map, \App\Tests\Support\Scenario $s, string $token): array
    {
        $states = [];
        foreach ($map->zones($s->performance, $token)[0]['seats'] as $seat) {
            $states[$seat['id']] = $seat['state'];
        }

        return $states;
    }

    public function testAHeldSeatIsMineForItsOwnerAndHeldForOthers(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        self::assertSame('mine', $this->states($this->map(), $s, 'client-A')[$s->seatId(0)]);
        self::assertSame('held', $this->states($this->map(), $s, 'client-B')[$s->seatId(0)]);
        self::assertSame('free', $this->states($this->map(), $s, 'client-B')[$s->seatId(1)]);
    }

    public function testAnExpiredHoldShowsAsFree(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
        $this->expireHold($s, 0);

        self::assertSame('free', $this->states($this->map(), $s, 'client-B')[$s->seatId(0)]);
    }

    public function testASoldSeatShowsAsSoldToEveryone(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => 'full'], $s->client, 'client-A');

        self::assertSame('sold', $this->states($this->map(), $s, 'client-A')[$s->seatId(0)]);
        self::assertSame('sold', $this->states($this->map(), $s, 'client-B')[$s->seatId(0)]);
    }

    public function testZoneCountersAndFullTariffPrice(): void
    {
        $s = $this->createScenario(seatCount: 6);
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'client-A');

        $zone = $this->map()->zones($s->performance, 'client-A')[0];

        self::assertSame(6, $zone['total']);
        self::assertSame(4, $zone['free']);
        self::assertSame(2, $zone['mine']);
        self::assertSame(10000, $zone['priceCents']); // prix du plein tarif défini par le scénario
    }

    public function testHeldByReturnsOnlyTheLiveHoldsOfThatClient(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'client-A');
        $this->holds()->hold($s->performance, [$s->seatId(2)], 'client-B');
        $this->expireHold($s, 1);

        $held = $this->map()->heldBy($s->performance, 'client-A');

        self::assertCount(1, $held);
        self::assertSame($s->seatId(0), $held[0]['seatId']);
        self::assertSame('A1', $held[0]['label']);
    }

    public function testFreeSeatIdsInZoneSkipsHeldAndSoldSeats(): void
    {
        $s = $this->createScenario(seatCount: 6);
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
        $this->payOrder($s, [1 => 'full'], $s->client, 'client-B');

        $ids = $this->map()->freeSeatIdsInZone($s->performance, $s->zone->getId(), 3);

        self::assertSame([$s->seatId(2), $s->seatId(3), $s->seatId(4)], $ids);
        self::assertSame([], $this->map()->freeSeatIdsInZone($s->performance, $s->zone->getId(), 0));
    }

    public function testFreeCountsTreatExpiredHoldsAsFree(): void
    {
        $s = $this->createScenario(seatCount: 6);
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'client-A');
        $this->expireHold($s, 0);

        $counts = $this->map()->freeCounts();

        self::assertSame(5, $counts[$s->performance->getId()]);
    }
}
