<?php

namespace App\Service;

use App\Entity\Ticket;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Billets au format PDF (210 × 100 mm), une page par billet. Le QR code est inclus en SVG :
 * aucune extension graphique (gd, imagick) n'est nécessaire.
 */
final class TicketPdfRenderer
{
    public function __construct(
        private readonly Environment $twig,
        private readonly TicketRenderer $qr,
        #[Autowire('%kernel.cache_dir%/dompdf')]
        private readonly string $workDir,
    ) {
    }

    /** @param iterable<Ticket> $tickets */
    public function render(iterable $tickets): string
    {
        $items = [];
        foreach ($tickets as $ticket) {
            $items[] = [
                'ticket' => $ticket,
                'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr->qrSvg($ticket, 300)),
            ];
        }
        if ([] === $items) {
            throw new \InvalidArgumentException('Aucun billet à imprimer.');
        }

        // Le cache des polices est écrit hors de vendor/, que le serveur web ne peut pas modifier.
        if (!is_dir($this->workDir)) {
            mkdir($this->workDir, 0775, true);
        }
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans'); // gère les accents et les caractères typographiques
        $options->set('isRemoteEnabled', false);
        $options->set('tempDir', $this->workDir);
        $options->set('fontCache', $this->workDir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->twig->render('ticket/pdf.html.twig', ['items' => $items]), 'UTF-8');
        // Format billet : 210 × 100 mm (en points), une page par billet.
        $dompdf->setPaper([0, 0, 595.28, 283.46]);
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
