<?php

namespace App\Service;

use App\Entity\User;
use App\Exception\BusinessRuleException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création d'un compte client. Le rôle est toujours ROLE_CLIENT : un visiteur ne peut jamais
 * se donner un rôle de guichetier ou d'administrateur par ce chemin.
 */
final class RegistrationService
{
    public const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    /** @throws BusinessRuleException message destiné à être affiché à l'utilisateur */
    public function register(string $fullName, string $email, string $password): User
    {
        $fullName = trim($fullName);
        $email = mb_strtolower(trim($email));

        if ('' === $fullName) {
            throw new BusinessRuleException('Le nom est obligatoire.');
        }
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new BusinessRuleException('Adresse e-mail invalide.');
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new BusinessRuleException(sprintf('Le mot de passe doit contenir au moins %d caractères.', self::MIN_PASSWORD_LENGTH));
        }
        if (null !== $this->em->getRepository(User::class)->findOneBy(['email' => $email])) {
            throw new BusinessRuleException('Un compte existe déjà avec cette adresse e-mail.');
        }

        $user = (new User())->setEmail($email)->setFullName($fullName)->setRoles(['ROLE_CLIENT']);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Deux inscriptions simultanées avec la même adresse : la contrainte unique de la base tranche.
            throw new BusinessRuleException('Un compte existe déjà avec cette adresse e-mail.');
        }

        return $user;
    }
}
