<?php

namespace App\Service;

use App\Entity\Ticket;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Fabrique le QR code d'un billet, en SVG : aucune extension graphique (gd, imagick) n'est
 * nécessaire. Le billet imprimable en PDF est composé par TicketPdfRenderer.
 */
final class TicketRenderer
{
    /** Le QR code contient uniquement le jeton aléatoire du billet. */
    public function qrSvg(Ticket $ticket, int $size = 200): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd()));
        $svg = $writer->writeString($ticket->getQrToken());

        // On retire le prologue XML pour pouvoir inclure le SVG dans une page ou dans un autre SVG.
        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
