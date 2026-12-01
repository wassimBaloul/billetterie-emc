<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\Ticket;
use App\Enum\TicketStatus;
use App\Security\OrderVoter;
use App\Exception\BusinessRuleException;
use App\Entity\User;
use App\Service\RefundService;
use App\Service\TicketPdfRenderer;
use App\Service\TicketRenderer;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Confirmation de commande, billets avec QR code, téléchargement en PDF et annulation. */
class OrderController extends AbstractController
{
    #[Route('/orders/{id}', name: 'app_order_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function show(Order $order, TicketRenderer $renderer, RefundService $refunds, ClockInterface $clock): Response
    {
        $qr = [];
        foreach ($order->getTickets() as $ticket) {
            $qr[$ticket->getId()] = $renderer->qrSvg($ticket, 180);
        }

        $first = $order->getTickets()->first();
        $deadline = $first ? $refunds->customerCancelDeadline($order) : null;

        return $this->render('front/order.html.twig', [
            'order' => $order,
            'performance' => $first ? $first->getPerformanceSeat()->getPerformance() : null,
            'qr' => $qr,
            'cancelUntil' => $deadline,
            'canCancel' => null !== $deadline && $clock->now() <= $deadline,
        ]);
    }

    /** Annulation par le client lui-même : remboursement intégral et places libérées (règle R5). */
    #[Route('/orders/{id}/cancel', name: 'app_order_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function cancel(Order $order, Request $request, RefundService $refunds): Response
    {
        if (!$this->isCsrfTokenValid('cancel-order-'.$order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, veuillez réessayer.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();
        try {
            $refunds->cancelByCustomer($order, $user);
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        $this->addFlash('success', 'Commande annulée : vous êtes remboursé et les places sont libérées.');

        return $this->redirectToRoute('app_account_orders');
    }

    /** Tous les billets valides de la commande, un par page, dans un seul PDF. */
    #[Route('/orders/{id}/tickets/download', name: 'app_order_tickets_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function downloadAll(Order $order, TicketPdfRenderer $pdf): Response
    {
        $tickets = $order->getTickets()->filter(
            static fn (Ticket $ticket): bool => TicketStatus::Valid === $ticket->getStatus()
        )->toArray();
        if ([] === $tickets) {
            throw new NotFoundHttpException('Cette commande ne contient aucun billet valide.');
        }

        return $this->pdfResponse($pdf->render($tickets), sprintf('billets-commande-%d.pdf', $order->getId()));
    }

    #[Route('/orders/{orderId}/tickets/{ticketId}/download', name: 'app_ticket_download', requirements: ['orderId' => '\d+', 'ticketId' => '\d+'], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function download(
        #[MapEntity(id: 'orderId')] Order $order,
        #[MapEntity(id: 'ticketId')] Ticket $ticket,
        TicketPdfRenderer $pdf,
    ): Response {
        if ($ticket->getOrder()?->getId() !== $order->getId()) {
            throw new NotFoundHttpException();
        }
        // Un billet annulé ou déjà utilisé ne doit plus pouvoir être réimprimé.
        if (TicketStatus::Valid !== $ticket->getStatus()) {
            throw new NotFoundHttpException('Ce billet n\'est plus valide.');
        }

        return $this->pdfResponse($pdf->render([$ticket]), sprintf('billet-%d-%d.pdf', $order->getId(), $ticket->getId()));
    }

    private function pdfResponse(string $content, string $filename): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
        ]);
    }
}
