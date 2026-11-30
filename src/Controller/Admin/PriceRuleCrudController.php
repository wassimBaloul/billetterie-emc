<?php

namespace App\Controller\Admin;

use App\Entity\PriceRule;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class PriceRuleCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return PriceRule::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield AssociationField::new('performance', 'Représentation');
        yield AssociationField::new('zone', 'Zone');
        yield AssociationField::new('tariff', 'Tarif');
        yield IntegerField::new('amountCents', 'Montant (centimes MAD)');
    }
}
