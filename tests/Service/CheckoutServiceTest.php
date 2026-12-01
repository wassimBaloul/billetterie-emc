<?php

namespace App\Tests\Service;

use App\Dto\CartLine;
use App\Entity\PriceRule;
use App\Entity\Tariff;
use App\Entity\Ticket;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use App\Exception\BusinessRuleException;
use App\Exception\SeatUnavailableException;
use App\Tests\Support\DatabaseTestCase;

/** R3 et R4 : un paiement réussi émet les billets, un paiement raté libère les places. */
final class CheckoutServiceTest extends DatabaseTestCase
{
    public function testSuccessfulCheckoutSellsSeatsAndIssuesTickets(): void
    {
        $s = $this->createScenario();

        $order = $this->payOrder($s, [0 => Tariff::FULL, 1 => Tariff::REDUCED], $s->client);

        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(16000, $order->getTotalCents());
        self::assertSame(2, $this->countRows('ticket'));
        self::assertSame(1, $this->countRows('payment'));
        self::assertSame('succeeded', $this->db->fetchOne('SELECT status FROM payment'));
        foreach ([0, 1] as $index) {
            self::assertSame('sold', $this->seatRow($s, $index)['status']);
            self::assertNull($this->seatRow($s, $index)['hold_token']);
        }
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(DISTINCT qr_token) FROM ticket'));
        self::assertSame([6000, 10000], array_map('intval', $this->db->fetchFirstColumn('SELECT price_cents FROM ticket ORDER BY price_cents')));
    }

    public function testTicketPriceIsFrozenWhenTheTariffChangesLater(): void
    {
        $s = $this->createScenario();
        $order = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        // Le prix de la grille augmente après la vente.
        $this->db->executeStatement('UPDATE price_rule SET amount_cents = 99999');
        $this->em->clear();

        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['order' => $order->getId()]);
        self::assertSame(10000, $ticket->getPriceCents());
        self::assertSame(99999, $this->em->getRepository(PriceRule::class)->findOneBy([])->getAmountCents());
    }

    public function testFailedPaymentReleasesSeatsAndCancelsTheOrder(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1)], 'jeton-test');
        $this->gateway->failNext();

        $order = $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::FULL, 1 => Tariff::FULL]),
            'jeton-test',
            OrderChannel::Online,
            $s->client,
        );

        self::assertSame(OrderStatus::Cancelled, $order->getStatus());
        self::assertSame(0, $this->countRows('ticket'));
        self::assertSame('failed', $this->db->fetchOne('SELECT status FROM payment'));
        foreach ([0, 1] as $index) {
            self::assertSame('free', $this->seatRow($s, $index)['status']);
        }

        // Les places sont de nouveau disponibles pour un autre client.
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'autre-jeton');
        self::assertSame('autre-jeton', $this->seatRow($s, 0)['hold_token']);
    }

    public function testCheckoutNeedsAHold(): void
    {
        $s = $this->createScenario();

        $this->expectException(SeatUnavailableException::class);
        $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::FULL]),
            'jeton-test',
            OrderChannel::Online,
            $s->client,
        );
    }

    public function testCheckoutIsRefusedForSeatsHeldByAnotherClient(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'client-A');

        try {
            $this->checkoutService()->checkout(
                $s->performance,
                $this->lines($s, [0 => Tariff::FULL]),
                'client-B',
                OrderChannel::Online,
                $s->otherClient,
            );
            self::fail('Le paiement aurait dû être refusé.');
        } catch (SeatUnavailableException) {
            // attendu
        }

        self::assertSame('held', $this->seatRow($s, 0)['status']);
        self::assertSame(0, $this->countRows('orders'));
    }

    public function testCheckoutIsRefusedOnceTheHoldHasExpired(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'jeton-test');
        $this->expireHold($s, 0);

        $this->expectException(SeatUnavailableException::class);
        $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::FULL]),
            'jeton-test',
            OrderChannel::Online,
            $s->client,
        );
    }

    public function testSubmittingTheSamePaymentTwiceCreatesOneOrder(): void
    {
        $s = $this->createScenario();
        $first = $this->payOrder($s, [0 => Tariff::FULL], $s->client);

        $second = $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::FULL]),
            'jeton-test',
            OrderChannel::Online,
            $s->client,
        );

        self::assertSame($first->getId(), $second->getId());
        self::assertSame(1, $this->countRows('orders'));
        self::assertSame(1, $this->countRows('payment'));
        self::assertSame(1, $this->countRows('ticket'));
    }

    public function testGroupTariffNeedsTheMinimumNumberOfTickets(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0), $s->seatId(1), $s->seatId(2)], 'jeton-test');

        // Le seuil du tarif groupe est de 3 billets dans ce scénario.
        try {
            $this->checkoutService()->checkout(
                $s->performance,
                $this->lines($s, [0 => Tariff::GROUP, 1 => Tariff::GROUP, 2 => Tariff::FULL]),
                'jeton-test',
                OrderChannel::Online,
                $s->client,
            );
            self::fail('Deux billets groupe sont sous le seuil.');
        } catch (BusinessRuleException) {
            // attendu
        }
        self::assertSame(0, $this->countRows('orders'));

        $order = $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::GROUP, 1 => Tariff::GROUP, 2 => Tariff::GROUP]),
            'jeton-test',
            OrderChannel::Online,
            $s->client,
        );
        self::assertSame(24000, $order->getTotalCents());
    }

    public function testInvitationIsReservedToStaffAndNeedsAMotive(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'jeton-test');
        $lines = $this->lines($s, [0 => Tariff::INVITATION]);

        // Un client en ligne ne peut pas se servir une invitation.
        try {
            $this->checkoutService()->checkout($s->performance, $lines, 'jeton-test', OrderChannel::Online, $s->client, null, 'Presse');
            self::fail('Invitation refusée à un client.');
        } catch (BusinessRuleException) {
        }

        // Le guichetier ne peut pas la vendre sans motif.
        try {
            $this->checkoutService()->checkout($s->performance, $lines, 'jeton-test', OrderChannel::BoxOffice, $s->client, $s->boxOffice);
            self::fail('Invitation refusée sans motif.');
        } catch (BusinessRuleException) {
        }
        self::assertSame(0, $this->countRows('orders'));

        // Avec un motif, le guichetier peut la vendre.
        $order = $this->checkoutService()->checkout($s->performance, $lines, 'jeton-test', OrderChannel::BoxOffice, $s->client, $s->boxOffice, 'Presse');
        self::assertSame(OrderStatus::Paid, $order->getStatus());
        self::assertSame(0, $order->getTotalCents());
        self::assertSame($s->boxOffice->getId(), $order->getSoldBy()->getId());
    }

    public function testBoxOfficeChannelIsReservedToStaff(): void
    {
        $s = $this->createScenario();
        $this->holds()->hold($s->performance, [$s->seatId(0)], 'jeton-test');

        $this->expectException(BusinessRuleException::class);
        $this->checkoutService()->checkout(
            $s->performance,
            $this->lines($s, [0 => Tariff::FULL]),
            'jeton-test',
            OrderChannel::BoxOffice,
            $s->client,
            $s->client,
        );
    }

    public function testCheckoutIsRefusedWhenTheSameSeatAppearsTwice(): void
    {
        $s = $this->createScenario();
        $lines = [
            new CartLine($s->seatId(0), $s->tariffs[Tariff::FULL]),
            new CartLine($s->seatId(0), $s->tariffs[Tariff::REDUCED]),
        ];

        $this->expectException(BusinessRuleException::class);
        $this->checkoutService()->checkout($s->performance, $lines, 'jeton-test', OrderChannel::Online, $s->client);
    }
}
