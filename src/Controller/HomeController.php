<?php

namespace App\Controller;

use App\Enum\PerformanceStatus;
use App\Service\SeatMapService;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue public : événements et représentations en vente. */
class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(EntityManagerInterface $em, ClockInterface $clock, SeatMapService $map): Response
    {
        $performances = $em->createQuery(
            'SELECT p, e FROM App\Entity\Performance p JOIN p.event e
             WHERE p.status = :status AND p.startsAt > :now
             ORDER BY p.startsAt ASC'
        )
            ->setParameter('status', PerformanceStatus::OnSale->value)
            ->setParameter('now', $clock->now(), Types::DATETIME_IMMUTABLE)
            ->getResult();

        $groups = [];
        foreach ($performances as $performance) {
            $event = $performance->getEvent();
            $groups[$event->getId()] ??= ['event' => $event, 'performances' => []];
            $groups[$event->getId()]['performances'][] = $performance;
        }

        return $this->render('front/catalogue.html.twig', [
            'groups' => array_values($groups),
            'free' => $map->freeCounts(),
        ]);
    }
}
