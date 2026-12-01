<?php

namespace App\Tests\Service;

use App\Enum\PerformanceStatus;
use App\Exception\BusinessRuleException;
use App\Exception\SeatUnavailableException;
use App\Tests\Support\DatabaseTestCase;

/** R1 et R2 : une place ne se retient qu'une fois, et seulement pour un temps limité. */
final class SeatHoldServiceTest extends DatabaseTestCase
{
    public function testHoldMarksSeatsAsHeldWithAnExpiry(): void
    {
        $s = $this->createScenario();

        $expires = $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'client-A');

        foreach ([0, 1] as $index) {
            $row = $this->seatRow($s, $index);
            self::assertSame('held', $row['status']);
            self::assertSame('client-A', $row['hold_token']);
        }
        self::assertSame('free', $this->seatRow($s, 2)['status']);
        // 10 minutes de retenue, avec une marge pour la durée d'exécution du test.
        self::assertGreaterThan(new \DateTimeImmutable('+9 minutes'), $expires);
        self::assertLessThan(new \DateTimeImmutable('+11 minutes'), $expires);
    }

    public function testSecondClientCannotHoldASeatAlreadyHeld(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        $this->expectException(SeatUnavailableException::class);
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-B');
    }

    public function testFailedHoldIsAllOrNothing(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(1)], 'client-A');

        try {
            $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'client-B');
            self::fail('La retenue aurait dû échouer.');
        } catch (SeatUnavailableException) {
            // attendu
        }

        // La place 0 était libre, mais comme la place 1 ne l'était pas, rien ne doit être retenu.
        self::assertSame('free', $this->seatRow($s, 0)['status']);
        self::assertSame('client-A', $this->seatRow($s, 1)['hold_token']);
    }

    public function testExpiredHoldCanBeTakenByAnotherClient(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
        $this->expireHold($s, 0);

        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-B');

        self::assertSame('client-B', $this->seatRow($s, 0)['hold_token']);
    }

    public function testClientCanRenewItsOwnHold(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        self::assertSame('client-A', $this->seatRow($s, 0)['hold_token']);
    }

    public function testReleaseFreesOnlyTheSeatsOfThatToken(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
        $this->holds()->hold($s->performance, [$s->seatId(1)], 'client-B');

        $released = $this->holds()->release('client-A');

        self::assertSame(1, $released);
        self::assertSame('free', $this->seatRow($s, 0)['status']);
        self::assertSame('held', $this->seatRow($s, 1)['status']);
    }

    public function testReleaseExpiredFreesOnlyExpiredHolds(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
        $this->holds()->hold($s->performance, [$s->seatId(1)], 'client-B');
        $this->expireHold($s, 0);

        $released = $this->holds()->releaseExpired();

        self::assertSame(1, $released);
        self::assertSame('free', $this->seatRow($s, 0)['status']);
        self::assertNull($this->seatRow($s, 0)['hold_token']);
        self::assertSame('held', $this->seatRow($s, 1)['status']);
    }

    public function testCannotHoldWhenSalesAreClosed(): void
    {
        $s = $this->createScenario();
        $s->performance->setStatus(PerformanceStatus::Cancelled);
        $this->em->flush();

        $this->expectException(BusinessRuleException::class);
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
    }

    public function testCannotHoldAfterTheShowHasStarted(): void
    {
        $s = $this->createScenario('-1 hour');

        $this->expectException(BusinessRuleException::class);
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');
    }

    public function testCannotHoldWithoutSeats(): void
    {
        $s = $this->createScenario();

        $this->expectException(BusinessRuleException::class);
        $this->holds()->hold($s->performance, [], 'client-A');
    }
}
