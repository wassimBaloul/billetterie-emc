<?php

namespace App\Command;

use App\Service\SeatHoldService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:holds:release-expired',
    description: 'Libère les places dont la retenue a expiré (filet de sécurité, à planifier chaque minute).',
)]
final class ReleaseExpiredHoldsCommand extends Command
{
    public function __construct(private readonly SeatHoldService $holds)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('%d place(s) libérée(s).', $this->holds->releaseExpired()));

        return Command::SUCCESS;
    }
}
