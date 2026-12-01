<?php

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Entity\Order;
use App\Entity\Performance;
use App\Entity\PriceRule;
use App\Entity\Seat;
use App\Entity\SeatingPlan;
use App\Entity\Tariff;
use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        // Le tableau de bord est la page de statistiques (remplissage et recettes).
        return $this->redirectToRoute('app_admin_stats');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Billetterie — Back-office');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-chart-line');

        yield MenuItem::section('Salle');
        yield MenuItem::linkTo(VenueCrudController::class, 'Salles', 'fa fa-building');
        yield MenuItem::linkTo(SeatingPlanCrudController::class, 'Plans de salle', 'fa fa-table-cells');
        yield MenuItem::linkTo(ZoneCrudController::class, 'Zones', 'fa fa-layer-group');
        yield MenuItem::linkTo(SeatCrudController::class, 'Places', 'fa fa-chair');

        yield MenuItem::section('Programmation');
        yield MenuItem::linkTo(EventCrudController::class, 'Événements', 'fa fa-masks-theater');
        yield MenuItem::linkTo(PerformanceCrudController::class, 'Représentations', 'fa fa-calendar');
        yield MenuItem::linkTo(TariffCrudController::class, 'Tarifs', 'fa fa-tags');
        yield MenuItem::linkTo(PriceRuleCrudController::class, 'Prix par zone', 'fa fa-coins');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');
        yield MenuItem::linkTo(TicketCrudController::class, 'Billets', 'fa fa-ticket');

        yield MenuItem::section('Administration');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');
    }
}
