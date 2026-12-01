<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Service\RegistrationService;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/** Un visiteur peut créer un compte client, et seulement un compte client. */
final class RegistrationServiceTest extends DatabaseTestCase
{
    private function hasher(): UserPasswordHasherInterface
    {
        // bcrypt au coût minimal : rapide, et sans dépendre de la configuration de l'application.
        return new UserPasswordHasher(new PasswordHasherFactory([
            PasswordAuthenticatedUserInterface::class => ['algorithm' => 'bcrypt', 'cost' => 4],
        ]));
    }

    private function service(): RegistrationService
    {
        return new RegistrationService($this->em, $this->hasher());
    }

    public function testRegistersAClientWithAHashedPassword(): void
    {
        $user = $this->service()->register('  Salma Alaoui ', '  Salma@Example.MA ', 'motdepasse1');

        $this->em->clear();
        $saved = $this->em->getRepository(User::class)->find($user->getId());

        self::assertSame('salma@example.ma', $saved->getEmail(), 'L\'adresse est normalisée en minuscules.');
        self::assertSame('Salma Alaoui', $saved->getFullName());
        self::assertSame(['ROLE_CLIENT', 'ROLE_USER'], $saved->getRoles(), 'Jamais plus qu\'un rôle client.');
        self::assertNotSame('motdepasse1', $saved->getPassword(), 'Le mot de passe ne doit jamais être stocké en clair.');
        self::assertTrue($this->hasher()->isPasswordValid($saved, 'motdepasse1'));
    }

    public function testAnExistingEmailIsRefusedWhateverItsCase(): void
    {
        $this->service()->register('Salma', 'salma@example.ma', 'motdepasse1');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('existe déjà');

        $this->service()->register('Autre Salma', 'SALMA@example.ma', 'motdepasse2');
    }

    public function testAShortPasswordIsRefused(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('8 caractères');

        $this->service()->register('Salma', 'salma@example.ma', 'court');
    }

    public function testAnInvalidEmailIsRefused(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('e-mail invalide');

        $this->service()->register('Salma', 'pas-un-email', 'motdepasse1');
    }

    public function testAnEmptyNameIsRefused(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('nom est obligatoire');

        $this->service()->register('   ', 'salma@example.ma', 'motdepasse1');
    }

    public function testNothingIsSavedWhenTheRegistrationIsRefused(): void
    {
        try {
            $this->service()->register('Salma', 'salma@example.ma', 'court');
        } catch (BusinessRuleException) {
        }

        self::assertSame(0, $this->countRows('app_user'));
    }
}
