<?php

namespace App\Tests\Service;

use App\Tests\Support\DatabaseTestCase;

/** R5 : la date limite d'annulation affichée au client est celle que le service applique. */
final class RefundDeadlineTest extends DatabaseTestCase
{
    public function testTheDeadlineIsTheStartMinusTheConfiguredHours(): void
    {
        $s = $this->createScenario('+7 days');
        $order = $this->payOrder($s, [0 => 'full'], $s->client);

        $deadline = $this->refundService()->customerCancelDeadline($order);

        self::assertEquals($s->performance->getStartsAt()->modify('-48 hours'), $deadline);
    }

    public function testThereIsNoDeadlineOnceTheOrderIsRefunded(): void
    {
        $s = $this->createScenario('+7 days');
        $order = $this->payOrder($s, [0 => 'full'], $s->client);
        $this->refundService()->cancelByCustomer($order, $s->client);

        self::assertNull($this->refundService()->customerCancelDeadline($order));
    }

    public function testCancellingThroughTheScreenFreesTheSeatForSale(): void
    {
        $s = $this->createScenario('+7 days');
        $order = $this->payOrder($s, [0 => 'full'], $s->client);

        $this->refundService()->cancelByCustomer($order, $s->client);

        self::assertSame('free', $this->seatRow($s, 0)['status']);
    }
}
