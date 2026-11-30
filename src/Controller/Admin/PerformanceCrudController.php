<?php

namespace App\Controller\Admin;

use App\Entity\Performance;
use App\Enum\PerformanceStatus;
use App\Service\PerformanceSeatGenerator;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

class PerformanceCrudController extends AbstractCrudController
{
    public function __construct(private readonly PerformanceSeatGenerator $seatGenerator)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Performance::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('event', 'Événement');
        yield AssociationField::new('seatingPlan', 'Plan de salle');
        yield DateTimeField::new('startsAt', 'Date et heure');
        yield ChoiceField::new('status', 'Statut')->setChoices(PerformanceStatus::cases());
    }

    /** À la création, on génère les places (libres) de la représentation. */
    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        parent::persistEntity($entityManager, $entityInstance);
        $this->seatGenerator->generate($entityInstance);
    }
}
