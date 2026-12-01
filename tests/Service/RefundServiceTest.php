<?php

namespace App\Tests\Service;

use App\Entity\Tariff;
use App\Entity\Ticket;
use App\Enum\OrderStatus;
use App\Enum\PerformanceStatus;
use App\Enum\TicketStatus;
use App\Exception\BusinessRuleException;
use App\Tests\Support\DatabaseTestCase;

/** R5 à R8 : annulation, remboursement, représentation annulée, remboursement unique. */
final class RefundServiceTest extends DatabaseTestCase
{
    public function testCustomerCancelsWellBeforeTheDeadline(): void
    {
        $s = $this->createScenario('+7 days');
        $order = $this->payOrder($s, [0 => Tariff::FULL, 1 => Tariff::REDUCED], $s->client);

        $refund = $this->refundService()->cancelByCustomer($order, $s->client);

        self::assertSame(16000, $refund->getAmountCents());
        self::assertSame(OrderStatus::Refunded, $order->getStatus());
        self::assertSame('refunded', $this->db->fetchOne('SELECT status FROM payment'));
        self::assertSame(['cancelled', 'cancelled'], $this->db->fetchFirstColumn('SELECT status FROM ticket'));
        foreach ([0, 1] as $index) {
            self::assertSame('free', $this->seatRow($s, $index)['status']);
            self::assertNull($this->seatRow($s, $index)['order_id']);
        }
        // Les places libérées peuvent être revendues.
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'autre-jeton');
    }

    public function testCustomerCannotCancelInsideTheDeadline(): void
    {
        $s = $this->createScenario('+24 hours');
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        try {
            $this->refundService()->cancelByCustomer($order, $s->client);
            self::fail('Moins de 48 h avant la représentation, le client ne peut plus annuler.');
        } catch (BusinessRuleException) {
            // attendu
        }

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(0, $this->countRows('refund'));
        self::assertSame('sold', $this->seatRow($s, 0)['status']);
    }

    public function testCustomerCannotCancelSomeoneElsesOrder(): void
    {
        $s = $this->createScenario();
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        $this->expectException(BusinessRuleException::class);
        $this->refundService()->cancelByCustomer($order, $s->otherClient);
    }

    public function testStaffCancellationNeedsAMotive(): void
    {
        $s = $this->createScenario('+24 hours');
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        try {
            $this->refundService()->cancelByStaff($order, $s->boxOffice, '   ');
            self::fail('Un motif est obligatoire.');
        } catch (BusinessRuleException) {
        }
        self::assertSame(0, $this->countRows('refund'));

        // Le guichetier peut annuler dans le délai où le client ne le peut plus, avec un motif.
        $refund = $this->refundService()->cancelByStaff($order, $s->boxOffice, 'Erreur de saisie');
        self::assertSame('Erreur de saisie', $refund->getReason());
        self::assertSame(OrderStatus::Refunded, $order->getStatus());
    }

    public function testAClientCannotUseTheStaffCancellation(): void
    {
        $s = $this->createScenario();
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        $this->expectException(BusinessRuleException::class);
        $this->refundService()->cancelByStaff($order, $s->client, 'Je veux annuler');
    }

    public function testRefundingTwiceCreatesASingleRefund(): void
    {
        $s = $this->createScenario();
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        $first = $this->refundService()->cancelByCustomer($order, $s->client);
        $second = $this->refundService()->cancelByCustomer($order, $s->client);

        self::assertSame($first->getId(), $second->getId());
        self::assertSame(1, $this->countRows('refund'));
    }

    public function testCancellingAPerformanceRefundsEveryPaidOrder(): void
    {
        $s = $this->createScenario();
        $first = $this->payOrder($s, [0 => Tariff::FULL], $s->client, 'jeton-1');
        $second = $this->payOrder($s, [1 => Tariff::REDUCED, 2 => Tariff::REDUCED], $s->otherClient, 'jeton-2');

        $refunds = $this->refundService()->cancelPerformance($s->performance, 'Artiste malade');

        self::assertCount(2, $refunds);
        self::assertSame(PerformanceStatus::Cancelled, $s->performance->getStatus());
        self::assertSame(OrderStatus::Refunded, $first->getStatus());
        self::assertSame(OrderStatus::Refunded, $second->getStatus());
        self::assertSame(2, $this->countRows('refund'));
        self::assertSame(
            [10000, 12000],
            array_map('intval', $this->db->fetchFirstColumn('SELECT amount_cents FROM refund ORDER BY amount_cents')),
        );

        // Les ventes sont fermées.
        try {
            $this->holds()->hold($s->performance, [$s->seatId(3)], 'jeton-3');
            self::fail('Plus aucune retenue possible sur une représentation annulée.');
        } catch (BusinessRuleException) {
        }

        // Relancer l'annulation ne rembourse personne une seconde fois.
        self::assertCount(0, $this->refundService()->cancelPerformance($s->performance, 'Artiste malade'));
        self::assertSame(2, $this->countRows('refund'));
    }

    public function testAUsedTicketBlocksAnIndividualRefund(): void
    {
        $s = $this->createScenario();
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['order' => $order->getId()]);
        $ticket->setStatus(TicketStatus::Used);
        $this->em->flush();

        try {
            $this->refundService()->cancelByStaff($order, $s->boxOffice, 'Demande du client');
            self::fail('Un billet utilisé ne se rembourse pas.');
        } catch (BusinessRuleException) {
        }

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(0, $this->countRows('refund'));
    }
}
