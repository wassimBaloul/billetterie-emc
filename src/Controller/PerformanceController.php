<?php

namespace App\Controller;

use App\Entity\Performance;
use App\Exception\BusinessRuleException;
use App\Exception\SeatUnavailableException;
use App\Service\HoldTokenProvider;
use App\Service\SeatHoldService;
use App\Service\SeatMapService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Plan de salle d'une représentation et retenue des places choisies. */
class PerformanceController extends AbstractController
{
    /** Nombre maximal de places par commande. */
    public const MAX_SEATS = 20;

    #[Route('/performance/{id}', name: 'app_performance', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Performance $performance, Request $request, SeatMapService $map, SeatHoldService $holds, HoldTokenProvider $tokens): Response
    {
        try {
            $holds->assertOnSale($performance);
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_home');
        }

        $token = $tokens->get();
        $zones = $map->zones($performance, $token);

        $seated = [];
        $standing = [];
        $minX = $minY = $maxX = $maxY = null;
        foreach ($zones as $zone) {
            if ($zone['standing']) {
                $standing[] = $zone;
                continue;
            }
            $seated[] = $zone;
            foreach ($zone['seats'] as $seat) {
                if (null === $seat['x'] || null === $seat['y']) {
                    continue;
                }
                $minX = null === $minX ? $seat['x'] : min($minX, $seat['x']);
                $maxX = null === $maxX ? $seat['x'] : max($maxX, $seat['x']);
                $minY = null === $minY ? $seat['y'] : min($minY, $seat['y']);
                $maxY = null === $maxY ? $seat['y'] : max($maxY, $seat['y']);
            }
        }

        $viewBox = null;
        $stage = null;
        if (null !== $minX) {
            $viewBox = sprintf('%d %d %d %d', $minX - 30, $minY - 70, $maxX - $minX + 60, $maxY - $minY + 110);
            $stage = ['x' => intdiv($minX + $maxX, 2), 'y' => $minY - 48];
        }

        $expiresAt = null;
        foreach ($map->heldBy($performance, $token) as $held) {
            if (null === $expiresAt || $held['expiresAt'] < $expiresAt) {
                $expiresAt = $held['expiresAt'];
            }
        }

        // Mode guichet : le personnel poursuit vers l'écran de vente au guichet, pas vers le paiement en ligne.
        $boxOffice = $request->query->getBoolean('guichet') && $this->isGranted('ROLE_BOX_OFFICE');

        return $this->render('front/performance.html.twig', [
            'performance' => $performance,
            'checkoutUrl' => $this->generateUrl($boxOffice ? 'app_box_office_checkout' : 'app_checkout', ['id' => $performance->getId()]),
            'boxOffice' => $boxOffice,
            'seated' => $seated,
            'standing' => $standing,
            'viewBox' => $viewBox,
            'stage' => $stage,
            'holdExpiresAt' => $expiresAt?->format(\DATE_ATOM),
            'maxSeats' => self::MAX_SEATS,
        ]);
    }

    /**
     * Remplace la sélection du client : ses retenues précédentes sont libérées, puis les nouvelles
     * places sont retenues d'un bloc (tout ou rien). Corps JSON : {"seats":[ids],"standing":{"zoneId":quantité}}.
     */
    #[Route('/performance/{id}/hold', name: 'app_performance_hold', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function hold(Performance $performance, Request $request, SeatMapService $map, SeatHoldService $holds, HoldTokenProvider $tokens): JsonResponse
    {
        if (!$this->isCsrfTokenValid('hold', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['ok' => false, 'message' => 'Session expirée, rechargez la page.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['ok' => false, 'message' => 'Requête invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $seatIds = array_values(array_unique(array_map('intval', (array) ($data['seats'] ?? []))));
        $standing = [];
        foreach ((array) ($data['standing'] ?? []) as $zoneId => $quantity) {
            if ((int) $quantity > 0) {
                $standing[(int) $zoneId] = (int) $quantity;
            }
        }
        if (\count($seatIds) + array_sum($standing) > self::MAX_SEATS) {
            return new JsonResponse(
                ['ok' => false, 'message' => sprintf('Une commande est limitée à %d places.', self::MAX_SEATS)],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $token = $tokens->get();
        // La sélection précédente est remplacée : on libère d'abord ce que ce client détenait.
        $holds->release($token);
        if ([] === $seatIds && [] === $standing) {
            return new JsonResponse(['ok' => true, 'count' => 0]);
        }

        try {
            $expires = null;
            for ($attempt = 0; $attempt < 3; ++$attempt) {
                $ids = $seatIds;
                foreach ($standing as $zoneId => $quantity) {
                    $free = $map->freeSeatIdsInZone($performance, $zoneId, $quantity);
                    if (\count($free) < $quantity) {
                        throw new BusinessRuleException('Il ne reste pas assez de places debout dans cette zone.');
                    }
                    array_push($ids, ...$free);
                }

                try {
                    $expires = $holds->hold($performance, $ids, $token);
                    break;
                } catch (SeatUnavailableException $e) {
                    // Zone debout : quelqu'un a pris une place entre la lecture et la retenue, on relit et on réessaie.
                    if ([] === $standing || 2 === $attempt) {
                        throw $e;
                    }
                }
            }
        } catch (BusinessRuleException $e) {
            return new JsonResponse(['ok' => false, 'message' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return new JsonResponse(['ok' => true, 'count' => \count($ids), 'expiresAt' => $expires?->format(\DATE_ATOM)]);
    }
}
