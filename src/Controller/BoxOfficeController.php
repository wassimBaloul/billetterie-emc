<?php

namespace App\Controller;

use App\Dto\CartLine;
use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use App\Enum\PerformanceStatus;
use App\Exception\BusinessRuleException;
use App\Security\OrderVoter;
use App\Service\CheckoutService;
use App\Service\HoldTokenProvider;
use App\Service\RefundService;
use App\Service\SeatMapService;
use App\Service\TariffOptionsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Vente au guichet. Même plan de salle et même mécanisme de retenue que la vente en ligne,
 * mais tous les tarifs sont proposés (invitation comprise) et la vente peut être anonyme.
 */
#[IsGranted('ROLE_BOX_OFFICE')]
#[Route('/guichet')]
class BoxOfficeController extends AbstractController
{
    #[Route('', name: 'app_box_office', methods: ['GET'])]
    public function home(EntityManagerInterface $em, ClockInterface $clock): Response
    {
        $performances = $em->createQuery(
            'SELECT p, e FROM '.Performance::class.' p JOIN p.event e
             WHERE p.status = :status AND p.startsAt > :now ORDER BY p.startsAt'
        )->setParameter('status', PerformanceStatus::OnSale)->setParameter('now', $clock->now())->getResult();

        $orders = $em->createQuery(
            'SELECT o FROM '.Order::class.' o ORDER BY o.id DESC'
        )->setMaxResults(25)->getResult();

        return $this->render('front/box_office_home.html.twig', ['performances' => $performances, 'orders' => $orders]);
    }

    #[Route('/performance/{id}/checkout', name: 'app_box_office_checkout', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function checkout(
        Performance $performance,
        Request $request,
        SeatMapService $map,
        HoldTokenProvider $tokens,
        CheckoutService $checkout,
        TariffOptionsProvider $tariffOptions,
        EntityManagerInterface $em,
    ): Response {
        $token = $tokens->get();
        $held = $map->heldBy($performance, $token);
        $back = $this->generateUrl('app_performance', ['id' => $performance->getId(), 'guichet' => 1]);
        if ([] === $held) {
            $this->addFlash('error', 'Aucune place retenue. Choisissez les places sur le plan.');

            return $this->redirect($back);
        }

        $options = $tariffOptions->forPerformance($performance, true);
        $self = $this->generateUrl('app_box_office_checkout', ['id' => $performance->getId()]);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('box-office-checkout', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Session expirée, veuillez réessayer.');

                return $this->redirect($self);
            }

            $lines = [];
            $choices = $request->request->all('tariff');
            foreach ($held as $h) {
                $option = $options[$h['zoneId']][(int) ($choices[$h['seatId']] ?? 0)] ?? null;
                if (null === $option) {
                    $this->addFlash('error', sprintf('Choisissez un tarif pour la place %s (%s).', $h['label'], $h['zoneName']));

                    return $this->redirect($self);
                }
                $lines[] = new CartLine($h['seatId'], $option['tariff']);
            }

            // Client facultatif : sans adresse, la vente est anonyme (passant au guichet).
            $customer = null;
            $email = mb_strtolower(trim((string) $request->request->get('customer_email')));
            if ('' !== $email) {
                $customer = $em->getRepository(User::class)->findOneBy(['email' => $email]);
                if (null === $customer) {
                    $this->addFlash('error', sprintf('Aucun compte client pour « %s ». Laissez le champ vide pour une vente anonyme.', $email));

                    return $this->redirect($self);
                }
            }
            $note = trim((string) $request->request->get('note'));

            /** @var User $seller */
            $seller = $this->getUser();
            try {
                $order = $checkout->checkout($performance, $lines, $token, OrderChannel::BoxOffice, $customer, $seller, '' === $note ? null : $note);
            } catch (BusinessRuleException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirect($self);
            }

            if (OrderStatus::Paid !== $order->getStatus()) {
                $this->addFlash('error', 'Le paiement a été refusé. Les places ont été libérées, recommencez.');

                return $this->redirect($back);
            }

            $this->addFlash('success', 'Vente enregistrée.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        $expiresAt = null;
        foreach ($held as $h) {
            if (null === $expiresAt || $h['expiresAt'] < $expiresAt) {
                $expiresAt = $h['expiresAt'];
            }
        }

        return $this->render('front/checkout.html.twig', [
            'performance' => $performance,
            'held' => $held,
            'options' => $options,
            'expiresAt' => $expiresAt?->format(\DATE_ATOM),
            'boxOffice' => true,
            'backUrl' => $back,
            'csrfId' => 'box-office-checkout',
        ]);
    }

    /** Annulation par le personnel : motif obligatoire, remboursement intégral (règle R6). */
    #[Route('/orders/{id}/cancel', name: 'app_box_office_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order')]
    public function cancel(Order $order, Request $request, RefundService $refunds): Response
    {
        $back = $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        if (!$this->isCsrfTokenValid('staff-cancel-order-'.$order->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Session expirée, veuillez réessayer.');

            return $back;
        }

        /** @var User $user */
        $user = $this->getUser();
        try {
            $refunds->cancelByStaff($order, $user, trim((string) $request->request->get('reason')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $back;
        }

        $this->addFlash('success', 'Commande annulée et remboursée.');

        return $back;
    }
}
