<?php

namespace App\Command;

use App\Service\Sheets\SalesSheetSynchronizer;
use App\Service\Sheets\SheetsClientInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:sheets:sync',
    description: 'Met à jour la feuille Google Sheets de la direction avec les ventes (planifiée chaque minute par le service « worker »).',
)]
final class SyncSalesSheetCommand extends Command
{
    public function __construct(
        private readonly SalesSheetSynchronizer $synchronizer,
        private readonly SheetsClientInterface $client,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Sans configuration Google, l'application fonctionne normalement : la synchronisation est facultative.
        if (!$this->client->isConfigured()) {
            $output->writeln('Synchronisation Google Sheets non configurée (GOOGLE_SHEETS_ID, GOOGLE_SERVICE_ACCOUNT_FILE) : rien à faire.');

            return Command::SUCCESS;
        }

        try {
            $result = $this->synchronizer->sync();
        } catch (\Throwable $e) {
            $output->writeln('<error>Échec de la synchronisation : '.$e->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('Feuille mise à jour : %d billet(s), %d représentation(s).', $result['tickets'], $result['performances']));

        return Command::SUCCESS;
    }
}
