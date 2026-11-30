<?php

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderChannel;
use App\Enum\OrderStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Lecture seule : les changements d'état (paiement, annulation, remboursement)
 * passent par les services métier (niveau 2), jamais par un formulaire libre.
 */
class OrderCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('customer', 'Client');
        yield AssociationField::new('soldBy', 'Vendu par');
        yield ChoiceField::new('channel', 'Canal')->setChoices(OrderChannel::cases());
        yield ChoiceField::new('status', 'Statut')->setChoices(OrderStatus::cases());
        yield IntegerField::new('totalCents', 'Total (centimes MAD)');
        yield TextField::new('note', 'Note')->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('paidAt', 'Payée le')->hideOnIndex();
        yield DateTimeField::new('cancelledAt', 'Annulée le')->hideOnIndex();
    }
}
