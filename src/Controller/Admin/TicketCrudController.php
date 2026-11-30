<?php

namespace App\Controller\Admin;

use App\Entity\Ticket;
use App\Enum\TicketStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** Lecture seule : un billet n'est créé et annulé que par le service de vente. */
class TicketCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Ticket::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setDefaultSort(['id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('order', 'Commande');
        yield AssociationField::new('performanceSeat', 'Place');
        yield AssociationField::new('tariff', 'Tarif');
        yield IntegerField::new('priceCents', 'Prix (centimes MAD)');
        yield ChoiceField::new('status', 'Statut')->setChoices(TicketStatus::cases());
        yield TextField::new('qrToken', 'Jeton QR')->hideOnIndex();
    }
}
