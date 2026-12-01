<?php

namespace App\Tests\Service;

use App\Entity\Ticket;
use App\Service\TicketRenderer;
use App\Tests\Support\DatabaseTestCase;

/** Le QR code est un SVG prêt à être inclus dans une page. */
final class TicketRendererTest extends DatabaseTestCase
{
    public function testQrSvgIsInlineReady(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => 'full'], $s->client);
        $this->em->clear();
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy([]);

        $svg = (new TicketRenderer())->qrSvg($ticket);

        self::assertStringStartsWith('<svg', $svg); // pas de prologue XML : on peut l'inclure dans une page
        self::assertNotFalse(simplexml_load_string($svg));
    }
}
