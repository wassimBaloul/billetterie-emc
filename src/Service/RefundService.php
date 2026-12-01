<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Performance;
use App\Entity\Refund;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\PerformanceStatus;
use App\Enum\RefundStatus;
use App\Enum\SeatStatus;
use App\Enum\TicketStatus;
use App\Exception\BusinessRuleException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Annulation de commande et remboursement (règles R5 à R8).
 *
 * Toutes les annulations passent par refundOrder(), qui verrouille la commande et ne rembourse
 * qu'une seule fois : une deuxième demande identique renvoie le remboursement déjà fait.
 */
final class RefundService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TariffPolicy $tariffPolicy,
        #[Autowire('%app.client_cancel_hours%')]
        private readonly int $clientCancelHours,
    ) {
    }

    /** R5 : le client annule sa propre commande, jusqu'à N heures avant la représentation. */
    public function cancelByCustomer(Order $order, User $actor): Refund
    {
        $customer = $order->getCustomer();
        if (null === $customer || $customer->getId() !== $actor->getId()) {
            throw new BusinessRuleException('Cette commande ne vous appartient pas.');
        }

        $deadline = $this->customerCancelDeadline($order);
        if (null !== $deadline && $this->clock->now() > $deadline) {
            throw new BusinessRuleException(sprintf(
                'L\'annulation en ligne n\'est plus possible moins de %d h avant la représentation.',
                $this->clientCancelHours
            ));
        }

        return $this->refundOrder($order, 'Annulation par le client');
    }

    /**
     * R5 : date limite d'annulation en ligne par le client (N heures avant la représentation).
     * Null si la commande n'est pas payée : il n'y a alors plus rien à annuler en ligne.
     */
    public function customerCancelDeadline(Order $order): ?\DateTimeImmutable
    {
        if (OrderStatus::Paid !== $order->getStatus()) {
            return null;
        }

        return $this->performanceOf($order)->getStartsAt()
            ->modify(sprintf('-%d hours', $this->clientCancelHours));
    }

    /** R6 : un guichetier ou un administrateur annule une commande, avec un motif, avant la représentation. */
    public function cancelByStaff(Order $order, User $actor, string $reason): Refund
    {
        if (!$this->tariffPolicy->isStaff($actor)) {
            throw new BusinessRuleException('Seul le personnel peut annuler la commande d\'un client.');
        }
        $reason = trim($reason);
        if ('' === $reason) {
            throw new BusinessRuleException('Un motif est obligatoire pour annuler une commande.');
        }
        if (OrderStatus::Paid === $order->getStatus()
            && $this->performanceOf($order)->getStartsAt() <= $this->clock->now()) {
            throw new BusinessRuleException('La représentation a déjà commencé.');
        }

        return $this->refundOrder($order, $reason);
    }

    /**
     * R7 : annule une représentation et rembourse intégralement toutes ses commandes payées.
     * Peut être relancée sans risque : les commandes déjà remboursées sont ignorées.
     *
     * @return list<Refund> remboursements effectués par cet appel
     */
    public function cancelPerformance(Performance $performance, string $reason): array
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new BusinessRuleException('Un motif est obligatoire pour annuler une représentation.');
        }

        // Ferme les ventes d'abord : plus aucune retenue ni aucun achat possible.
        $performance->setStatus(PerformanceStatus::Cancelled);
        $this->em->flush();

        /** @var list<Order> $orders */
        $orders = $this->em->createQuery(
            'SELECT DISTINCT o FROM '.Order::class.' o
             JOIN o.tickets t JOIN t.performanceSeat ps
             WHERE ps.performance = :performance AND o.status = :paid'
        )
            ->setParameter('performance', $performance)
            ->setParameter('paid', OrderStatus::Paid)
            ->getResult();

        $refunds = [];
        foreach ($orders as $order) {
            $refunds[] = $this->refundOrder($order, 'Représentation annulée : '.$reason, true);
        }

        return $refunds;
    }

    /**
     * Rembourse une commande payée, libère ses places et invalide ses billets, en une transaction.
     *
     * @param bool $force true pour une représentation annulée : les billets déjà utilisés sont aussi remboursés
     */
    private function refundOrder(Order $order, string $reason, bool $force = false): Refund
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            // Verrouille la commande et relit son état réel : deux demandes simultanées sont sérialisées.
            $locked = $this->em->find(Order::class, $order->getId())
                ?? throw new BusinessRuleException('Commande introuvable.');
            $this->em->refresh($locked, LockMode::PESSIMISTIC_WRITE);

            $key = 'refund-order-'.$locked->getId();

            if (OrderStatus::Refunded === $locked->getStatus()) {
                // R8 : déjà remboursée, on renvoie le remboursement existant sans en créer un second.
                $existing = $this->em->getRepository(Refund::class)->findOneBy(['idempotencyKey' => $key]);
                $connection->commit();

                return $existing ?? throw new \LogicException('Commande remboursée sans enregistrement de remboursement.');
            }
            if (OrderStatus::Paid !== $locked->getStatus()) {
                throw new BusinessRuleException('Seule une commande payée peut être remboursée.');
            }

            /** @var list<Ticket> $tickets */
            $tickets = $this->em->createQuery(
                'SELECT t, ps FROM '.Ticket::class.' t JOIN t.performanceSeat ps WHERE t.order = :order'
            )->setParameter('order', $locked)->setHint(Query::HINT_REFRESH, true)->getResult();

            if (!$force) {
                foreach ($tickets as $ticket) {
                    if (TicketStatus::Used === $ticket->getStatus()) {
                        throw new BusinessRuleException('Un billet déjà utilisé ne peut pas être remboursé.');
                    }
                }
            }

            $payment = $this->em->getRepository(Payment::class)
                ->findOneBy(['order' => $locked, 'status' => PaymentStatus::Succeeded])
                ?? throw new \LogicException('Commande payée sans paiement réussi.');

            $refund = (new Refund())
                ->setPayment($payment)
                ->setAmountCents($payment->getAmountCents())
                ->setStatus(RefundStatus::Done)
                ->setReason($reason)
                ->setIdempotencyKey($key);
            $payment->setStatus(PaymentStatus::Refunded);
            $locked->setStatus(OrderStatus::Refunded)->setCancelledAt($this->clock->now());

            foreach ($tickets as $ticket) {
                $ticket->setStatus(TicketStatus::Cancelled);
                $ticket->getPerformanceSeat()
                    ->setStatus(SeatStatus::Free)
                    ->setHoldToken(null)
                    ->setHoldExpiresAt(null)
                    ->setOrder(null);
            }

            $this->em->persist($refund);
            $this->em->flush();
            $connection->commit();

            return $refund;
        } catch (\Throwable $e) {
            $connection->rollBack();
            if (!$e instanceof BusinessRuleException) {
                $this->em->clear();
            }

            throw $e;
        }
    }

    private function performanceOf(Order $order): Performance
    {
        // DQL exige une entité racine dans le FROM : on récupère l'identifiant de la
        // représentation, puis on charge l'entité.
        $rows = $this->em->createQuery(
            'SELECT IDENTITY(ps.performance) AS performance_id FROM '.Ticket::class.' t JOIN t.performanceSeat ps WHERE t.order = :order'
        )->setParameter('order', $order)->setMaxResults(1)->getScalarResult();

        $performance = [] === $rows ? null : $this->em->find(Performance::class, (int) $rows[0]['performance_id']);

        return $performance ?? throw new BusinessRuleException('Cette commande ne contient aucun billet.');
    }
}
