<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Identifie le client qui retient des places : un jeton aléatoire gardé en session.
 * Il survit à la connexion (la session est conservée), ce qui permet de choisir ses places
 * avant de se connecter, puis de payer.
 */
final class HoldTokenProvider
{
    private const KEY = 'hold_token';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function get(): string
    {
        $session = $this->requestStack->getSession();
        $token = $session->get(self::KEY);
        if (!\is_string($token) || '' === $token) {
            $token = bin2hex(random_bytes(16));
            $session->set(self::KEY, $token);
        }

        return $token;
    }
}
