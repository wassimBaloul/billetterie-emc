<?php

namespace App\Controller\Admin;

use App\Entity\SeatingPlan;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class SeatingPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return SeatingPlan::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('venue', 'Salle');
        yield TextField::new('name', 'Nom de la configuration');
    }
}
