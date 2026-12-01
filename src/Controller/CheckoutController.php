<?php

namespace App\Controller;

use App\Dto\CartLine;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use App\Exception\BusinessRuleException;
use App\Service\CheckoutService;
use App\Service\HoldTokenProvider;
use App\Service\SeatMapService;
use App\Service\TariffOptionsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Choix des tarifs et paiement des places retenues. La connexion est exigée à cette étape. */
#[IsGranted('ROLE_USER')]
class CheckoutController extends AbstractController
{
    #[Route('/performance/{id}/checkout', name: 'app_checkout', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function checkout(
        Performance $performance,
        Request $request,
        SeatMapService $map,
        HoldTokenProvider $tokens,
        CheckoutService $checkout,
        TariffOptionsProvider $tariffOptions,
    ): Response {
        $token = $tokens->get();
        $held = $map->heldBy($performance, $token);
        if ([] === $held) {
            $this->addFlash('error', 'Vos places ne sont plus réservées. Choisissez-les à nouveau.');

            return $this->redirectToRoute('app_performance', ['id' => $performance->getId()]);
        }

        $options = $tariffOptions->forPerformance($performance, false);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('checkout', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Session expirée, veuillez réessayer.');

                return $this->redirectToRoute('app_checkout', ['id' => $performance->getId()]);
            }

            $choices = $request->request->all('tariff');
            $lines = [];
            foreach ($held as $h) {
                $tariffId = (int) ($choices[$h['seatId']] ?? 0);
                $option = $options[$h['zoneId']][$tariffId] ?? null;
                if (null === $option) {
                    $this->addFlash('error', sprintf('Choisissez un tarif pour la place %s (%s).', $h['label'], $h['zoneName']));

                    return $this->redirectToRoute('app_checkout', ['id' => $performance->getId()]);
                }
                $lines[] = new CartLine($h['seatId'], $option['tariff']);
            }

            /** @var User $user */
            $user = $this->getUser();
            try {
                $order = $checkout->checkout($performance, $lines, $token, OrderChannel::Online, $user);
            } catch (BusinessRuleException $e) {
                // Les places restent retenues : le client peut corriger son choix de tarif.
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_checkout', ['id' => $performance->getId()]);
            }

            if (OrderStatus::Paid !== $order->getStatus()) {
                $this->addFlash('error', 'Le paiement a été refusé. Vos places ont été libérées, vous pouvez recommencer.');

                return $this->redirectToRoute('app_performance', ['id' => $performance->getId()]);
            }

            $this->addFlash('success', 'Paiement accepté. Voici vos billets.');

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
        ]);
    }
}
