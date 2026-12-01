<?php

namespace App\Tests\Service;

use App\Entity\Ticket;
use App\Service\TicketPdfRenderer;
use App\Service\TicketRenderer;
use App\Tests\Support\DatabaseTestCase;

/** Les billets sont imprimés en PDF, une page par billet. */
final class TicketPdfRendererTest extends DatabaseTestCase
{
    private function renderer(): TicketPdfRenderer
    {
        return new TicketPdfRenderer(
            self::getContainer()->get('twig'),
            new TicketRenderer(),
            sys_get_temp_dir().'/billetterie-dompdf-test',
        );
    }

    public function testOnePagePerTicket(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => 'full', 1 => 'reduced'], $s->client);
        $this->em->clear();
        $tickets = $this->em->getRepository(Ticket::class)->findBy([], ['id' => 'ASC']);

        $pdf = $this->renderer()->render($tickets);

        self::assertStringStartsWith('%PDF', $pdf);
        self::assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf), 'Un billet = une page.');
    }

    public function testAnEmptyListIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->renderer()->render([]);
    }
}
