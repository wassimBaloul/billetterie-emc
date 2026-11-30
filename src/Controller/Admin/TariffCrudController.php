<?php

namespace App\Controller\Admin;

use App\Entity\Tariff;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class TariffCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Tariff::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('code', 'Code');
        yield TextField::new('label', 'Libellé');
        yield IntegerField::new('groupThreshold', 'Seuil groupe');
        yield \EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField::new('requiresProof', 'Justificatif requis');
        yield \EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField::new('staffOnly', 'Réservé au personnel');
    }
}
