<?php

namespace App\Tests\Service;

use App\Command\SyncSalesSheetCommand;
use App\Entity\Tariff;
use App\Service\DashboardStatsService;
use App\Service\Sheets\SalesSheetExporter;
use App\Service\Sheets\SalesSheetSynchronizer;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FakeSheetsClient;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Tester\CommandTester;

/** Le contenu envoyé à la direction doit coller aux ventes, sans donnée personnelle ni doublon. */
final class SalesSheetSyncTest extends DatabaseTestCase
{
    private function exporter(): SalesSheetExporter
    {
        return new SalesSheetExporter($this->db, new DashboardStatsService($this->db), new NativeClock());
    }

    public function testSalesRowsHaveOneLinePerTicketIncludingCancelled(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => Tariff::FULL, 1 => Tariff::REDUCED], $s->client, 'jeton-A');
        $orderB = $this->payOrder($s, [2 => Tariff::FULL], $s->otherClient, 'jeton-B');
        $this->refundService()->cancelByCustomer($orderB, $s->otherClient);

        $rows = $this->exporter()->salesRows();

        self::assertCount(4, $rows, 'en-tête + 3 billets');
        self::assertSame('Prix (MAD)', $rows[0][10]);
        $prices = array_column(\array_slice($rows, 1), 10);
        sort($prices);
        // Montants en MAD : 100 ou 100.0 sont le même nombre pour la feuille, on compare les valeurs.
        self::assertEquals([60, 100, 100], $prices);
        self::assertSame(['annulé', 'valide', 'valide'], $this->sorted(array_column(\array_slice($rows, 1), 11)));
        self::assertSame('En ligne', $rows[1][3]);
        self::assertMatchesRegularExpression('/^[A-Za-z]+\d+$/', $rows[1][8], 'place = rangée + numéro');
    }

    public function testNoPersonalDataIsExported(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => Tariff::FULL], $s->client, 'jeton-A');

        $dump = json_encode([$this->exporter()->salesRows(), $this->exporter()->summaryRows()], \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString($s->client->getEmail(), $dump);
        self::assertStringNotContainsString($s->client->getFullName(), $dump);
    }

    public function testSummaryMatchesDashboardFigures(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => Tariff::FULL, 1 => Tariff::REDUCED], $s->client, 'jeton-A');

        $rows = $this->exporter()->summaryRows();

        self::assertSame('Recettes totales (MAD)', $rows[1][0]);
        self::assertEquals(160, $rows[1][1]);
        self::assertSame(2, $rows[2][1]);
        // En-tête du tableau à l'index 5, première représentation à l'index 6 : 2 vendues sur 6.
        self::assertSame(2, $rows[6][3]);
        self::assertSame(6, $rows[6][4]);
        self::assertSame(33.3, $rows[6][5]);
        self::assertEquals(160, $rows[6][6]);
    }

    public function testSyncIsIdempotent(): void
    {
        $s = $this->createScenario();
        $this->payOrder($s, [0 => Tariff::FULL], $s->client, 'jeton-A');
        $client = new FakeSheetsClient();
        $sync = new SalesSheetSynchronizer($this->exporter(), $client);

        $first = $sync->sync();
        $tickets = $client->tabs[SalesSheetExporter::TAB_SALES];
        $second = $sync->sync();

        self::assertSame($first, $second);
        self::assertSame(['tickets' => 1, 'performances' => 1], $second);
        self::assertSame($tickets, $client->tabs[SalesSheetExporter::TAB_SALES], 'relancer ne duplique rien');
        self::assertSame(4, $client->writes);
    }

    public function testCommandDoesNothingWhenNotConfigured(): void
    {
        $client = new FakeSheetsClient(false);
        $tester = new CommandTester(new SyncSalesSheetCommand(new SalesSheetSynchronizer($this->exporter(), $client), $client));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('non configurée', $tester->getDisplay());
        self::assertSame(0, $client->writes);
    }

    public function testCommandReportsFailureWithoutCrashing(): void
    {
        $client = new FakeSheetsClient(true, new \RuntimeException('Google Sheets a refusé la requête : HTTP 403'));
        $tester = new CommandTester(new SyncSalesSheetCommand(new SalesSheetSynchronizer($this->exporter(), $client), $client));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('HTTP 403', $tester->getDisplay());
    }

    /** @param list<mixed> $values @return list<mixed> */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}