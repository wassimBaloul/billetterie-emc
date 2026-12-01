<?php

namespace App\Service;

use App\Dto\CartLine;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Performance;
use App\Entity\PerformanceSeat;
use App\Entity\PriceRule;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\SeatStatus;
use App\Exception\BusinessRuleException;
use App\Exception\SeatUnavailableException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\Clock\ClockInterface;

/**
 * Paiement d'une commande à partir de places déjà retenues (règles R3 et R4).
 *
 * Tout se passe dans une seule transaction : les lignes de places sont verrouillées, la
 * retenue est vérifiée, le prix est calculé, puis soit la commande est payée (places vendues,
 * billets émis avec leur prix figé), soit le paiement échoue (places libérées, commande annulée).
 * Il n'existe donc aucun état intermédiaire visible où la commande serait payée sans billets.
 */
final class CheckoutService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly SeatHoldService $holds,
        private readonly TariffPolicy $tariffPolicy,
        private readonly PaymentGatewayInterface $gateway,
    ) {
    }

    /**
     * @param list<CartLine> $lines     une ligne par place
     * @param User|null      $customer  client propriétaire de la commande
     * @param User|null      $seller    guichetier ou administrateur qui vend, le cas échéant
     * @param string|null    $note      motif de la vente (obligatoire pour une invitation)
     *
     * @return Order payée ; ou annulée (paiement refusé, places libérées) : tester getStatus()
     *
     * @throws BusinessRuleException    règle métier non respectée
     * @throws SeatUnavailableException retenue absente, expirée ou détenue par un autre client
     */
    public function checkout(
        Performance $performance,
        array $lines,
        string $holdToken,
        OrderChannel $channel,
        ?User $customer = null,
        ?User $seller = null,
        ?string $note = null,
    ): Order {
        if ([] === $lines) {
            throw new BusinessRuleException('La commande est vide.');
        }
        $seatIds = array_map(static fn (CartLine $line): int => $line->seatId, $lines);
        if (\count(array_unique($seatIds)) !== \count($seatIds)) {
            throw new BusinessRuleException('Une même place ne peut pas figurer deux fois dans la commande.');
        }

        $this->holds->assertOnSale($performance);

        if (OrderChannel::BoxOffice === $channel && !$this->tariffPolicy->isStaff($seller)) {
            throw new BusinessRuleException('La vente au guichet est réservée au personnel.');
        }
        $this->assertTariffsAllowed($lines, $seller, $note);

        sort($seatIds);
        $key = hash('sha256', sprintf('checkout|%d|%s|%s', $performance->getId(), $holdToken, implode(',', $seatIds)));

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $order = $this->process($performance, $lines, $seatIds, $holdToken, $key, $channel, $customer, $seller, $note);
            $this->em->flush();
            $connection->commit();

            return $order;
        } catch (\Throwable $e) {
            $connection->rollBack();
            if (!$e instanceof BusinessRuleException) {
                // Erreur technique : l'état en mémoire n'est plus fiable.
                $this->em->clear();
            }

            throw $e;
        }
    }

    /**
     * @param list<CartLine> $lines
     * @param list<int>      $seatIds
     */
    private function process(
        Performance $performance,
        array $lines,
        array $seatIds,
        string $holdToken,
        string $key,
        OrderChannel $channel,
        ?User $customer,
        ?User $seller,
        ?string $note,
    ): Order {
        // 1. Verrouille les lignes de places : un paiement concurrent attend ici.
        $this->em->getConnection()->executeQuery(
            'SELECT id FROM performance_seat WHERE performance_id = :performance AND seat_id IN (:seats) FOR UPDATE',
            ['performance' => $performance->getId(), 'seats' => $seatIds],
            ['seats' => ArrayParameterType::INTEGER],
        )->fetchAllAssociative();

        // 2. Rejeu : le même paiement validé deux fois ne crée qu'une commande.
        $existing = $this->em->getRepository(Payment::class)
            ->findOneBy(['idempotencyKey' => $key, 'status' => PaymentStatus::Succeeded]);
        if (null !== $existing) {
            return $existing->getOrder();
        }

        // 3. Relit l'état réel des places (le verrou est pris, personne ne peut le changer).
        /** @var list<PerformanceSeat> $rows */
        $rows = $this->em->createQuery(
            'SELECT ps, s, z FROM '.PerformanceSeat::class.' ps
             JOIN ps.seat s JOIN s.zone z
             WHERE ps.performance = :performance AND s.id IN (:seats)'
        )
            ->setParameter('performance', $performance)
            ->setParameter('seats', $seatIds)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        if (\count($rows) !== \count($seatIds)) {
            throw new BusinessRuleException('Une des places demandées n\'existe pas pour cette représentation.');
        }

        /** @var array<int, PerformanceSeat> $bySeatId */
        $bySeatId = [];
        $now = $this->clock->now();
        foreach ($rows as $row) {
            $bySeatId[$row->getSeat()->getId()] = $row;
            $expiry = $row->getHoldExpiresAt();
            $held = SeatStatus::Held === $row->getStatus()
                && $row->getHoldToken() === $holdToken
                && null !== $expiry
                && $expiry >= $now;
            if (!$held) {
                throw new SeatUnavailableException(
                    'Votre réservation a expiré ou une place n\'est plus disponible. Veuillez refaire votre choix.'
                );
            }
        }

        // 4. Prix : tarif choisi x zone de la place, figé sur chaque billet.
        $prices = $this->priceGrid($performance);
        $total = 0;
        $amounts = [];
        foreach ($lines as $line) {
            $zone = $bySeatId[$line->seatId]->getSeat()->getZone();
            $amount = $prices[$zone->getId()][$line->tariff->getId()] ?? null;
            if (null === $amount) {
                throw new BusinessRuleException(sprintf(
                    'Aucun prix n\'est défini pour le tarif « %s » dans la zone « %s ».',
                    $line->tariff->getLabel(),
                    $zone->getName()
                ));
            }
            $amounts[$line->seatId] = $amount;
            $total += $amount;
        }

        $order = (new Order())
            ->setChannel($channel)
            ->setCustomer($customer)
            ->setSoldBy($seller)
            ->setNote($note)
            ->setTotalCents($total);
        $payment = (new Payment())->setOrder($order)->setAmountCents($total);
        $order->getPayments()->add($payment);

        // 5. Paiement (simulé).
        if (!$this->gateway->charge($total, $key)) {
            foreach ($bySeatId as $row) {
                $row->setStatus(SeatStatus::Free)->setHoldToken(null)->setHoldExpiresAt(null);
            }
            $order->setStatus(OrderStatus::Cancelled)->setCancelledAt($now);
            // Une tentative échouée reçoit une clé aléatoire : le client pourra réessayer avec la même clé de rejeu.
            $payment->setStatus(PaymentStatus::Failed)->setIdempotencyKey(bin2hex(random_bytes(16)));
            $this->em->persist($order);

            return $order;
        }

        // 6. Succès : commande payée, places vendues, billets émis, dans la même transaction.
        $order->setStatus(OrderStatus::Paid)->setPaidAt($now);
        $payment->setStatus(PaymentStatus::Succeeded)->setIdempotencyKey($key);
        foreach ($lines as $line) {
            $row = $bySeatId[$line->seatId];
            $ticket = (new Ticket())
                ->setOrder($order)
                ->setPerformanceSeat($row)
                ->setTariff($line->tariff)
                ->setPriceCents($amounts[$line->seatId]);
            $order->getTickets()->add($ticket);
            $row->setStatus(SeatStatus::Sold)->setOrder($order)->setHoldToken(null)->setHoldExpiresAt(null);
        }
        $this->em->persist($order);

        return $order;
    }

    /** @param list<CartLine> $lines */
    private function assertTariffsAllowed(array $lines, ?User $seller, ?string $note): void
    {
        $perTariff = [];
        foreach ($lines as $line) {
            $id = $line->tariff->getId();
            $perTariff[$id] ??= ['tariff' => $line->tariff, 'count' => 0];
            ++$perTariff[$id]['count'];
        }
        foreach ($perTariff as $entry) {
            $this->tariffPolicy->assertCanSell($entry['tariff'], $seller, $entry['count'], $note);
        }
    }

    /** @return array<int, array<int, int>> montant en centimes, indexé par zone puis par tarif */
    private function priceGrid(Performance $performance): array
    {
        /** @var list<PriceRule> $rules */
        $rules = $this->em->createQuery(
            'SELECT pr, z, t FROM '.PriceRule::class.' pr JOIN pr.zone z JOIN pr.tariff t WHERE pr.performance = :performance'
        )->setParameter('performance', $performance)->getResult();

        $grid = [];
        foreach ($rules as $rule) {
            $grid[$rule->getZone()->getId()][$rule->getTariff()->getId()] = $rule->getAmountCents();
        }

        return $grid;
    }
}
