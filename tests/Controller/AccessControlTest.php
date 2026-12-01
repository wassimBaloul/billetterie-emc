<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Qui a le droit d'ouvrir quel écran. Ces pages sont aussi rendues pour de vrai : une erreur Twig ferait échouer le test. */
final class AccessControlTest extends WebTestCase
{
    private function login(KernelBrowser $client, string $role): void
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = (new User())
            ->setEmail(sprintf('%s-%s@test.local', strtolower($role), bin2hex(random_bytes(4))))
            ->setFullName('Test '.$role)
            ->setRoles([$role])
            ->setPassword('x');
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);
    }

    public function testAnonymousIsSentToLogin(): void
    {
        $client = static::createClient();
        foreach (['/guichet', '/admin/statistiques'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects(null, 302, $url);
            self::assertStringContainsString('/login', (string) $client->getResponse()->headers->get('Location'));
        }
    }

    public function testClientCannotReachStaffScreens(): void
    {
        $client = static::createClient();
        $this->login($client, 'ROLE_CLIENT');
        foreach (['/guichet', '/admin/statistiques'] as $url) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testBoxOfficeSeesCounterButNotDashboard(): void
    {
        $client = static::createClient();
        $this->login($client, 'ROLE_BOX_OFFICE');

        $client->request('GET', '/guichet');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/admin/statistiques');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminSeesCounterAndDashboard(): void
    {
        $client = static::createClient();
        $this->login($client, 'ROLE_ADMIN');

        $client->request('GET', '/guichet');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/admin/statistiques');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Tableau de bord');
    }

    public function testStaffCancelEndpointRefusesClients(): void
    {
        $client = static::createClient();
        $this->login($client, 'ROLE_CLIENT');
        $client->request('POST', '/guichet/orders/1/cancel');
        self::assertResponseStatusCodeSame(403);
    }
}
