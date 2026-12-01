<?php

namespace App\Controller\Admin;

use App\Service\DashboardStatsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tableau de bord : remplissage par représentation et par zone, recettes par tarif et par canal. */
#[IsGranted('ROLE_ADMIN')]
class StatsController extends AbstractController
{
    #[Route('/admin/statistiques', name: 'app_admin_stats', methods: ['GET'])]
    public function index(Request $request, DashboardStatsService $stats): Response
    {
        $performances = $stats->performances();

        // Représentation détaillée : celle demandée, sinon la prochaine à venir, sinon la dernière.
        $selected = $request->query->getInt('performance');
        $known = array_column($performances, 'id');
        if (!\in_array($selected, $known, true)) {
            $selected = $this->defaultPerformance($performances);
        }

        return $this->render('admin/stats.html.twig', [
            'totals' => $stats->totals(),
            'performances' => $performances,
            'selected' => $selected,
            'zones' => null === $selected ? [] : $stats->zones($selected),
            'tariffsForSelected' => null === $selected ? [] : $stats->tariffs($selected),
            'tariffsAll' => $stats->tariffs(),
            'channels' => $stats->channels(),
        ]);
    }

    /** @param list<array{id:int, startsAt:string}> $performances triées par date */
    private function defaultPerformance(array $performances): ?int
    {
        if ([] === $performances) {
            return null;
        }
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach ($performances as $performance) {
            if ($performance['startsAt'] >= $now) {
                return $performance['id'];
            }
        }

        return $performances[array_key_last($performances)]['id'];
    }
}
