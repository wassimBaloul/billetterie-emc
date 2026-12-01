<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Service\RefundService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Espace du client : l'historique de ses commandes. */
#[IsGranted('ROLE_USER')]
class AccountController extends AbstractController
{
    #[Route('/account/orders', name: 'app_account_orders', methods: ['GET'])]
    public function orders(EntityManagerInterface $em, RefundService $refunds, ClockInterface $clock): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $orders = $em->getRepository(Order::class)->findBy(['customer' => $user], ['createdAt' => 'DESC', 'id' => 'DESC']);

        $now = $clock->now();
        $rows = [];
        foreach ($orders as $order) {
            $first = $order->getTickets()->first();
            $deadline = $first ? $refunds->customerCancelDeadline($order) : null;
            $rows[] = [
                'order' => $order,
                'performance' => $first ? $first->getPerformanceSeat()->getPerformance() : null,
                'ticketCount' => $order->getTickets()->count(),
                'cancelUntil' => $deadline,
                'canCancel' => null !== $deadline && $now <= $deadline,
            ];
        }

        return $this->render('front/account_orders.html.twig', ['rows' => $rows]);
    }
}
