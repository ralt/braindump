<?php

declare(strict_types=1);

namespace App\Command;

use App\Database\Connections;
use App\Service\WorkReconciler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:reconcile-work', description: 'Recover pending recordings and retry durable external effects')]
final class ReconcileWorkCommand extends Command
{
    public function __construct(private Connections $connections, private WorkReconciler $reconciler) { parent::__construct(); }

    protected function configure(): void { $this->addOption('once', null, InputOption::VALUE_NONE, 'Run one bounded reconciliation pass'); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $db = $this->connections->get('worker');
        $db->executeStatement('LISTEN braindump_work');
        do {
            $this->reconciler->reconcile();
            if ($input->getOption('once')) { break; }
            // LISTEN is established before the first scan; missing a wakeup only delays the next scan.
            $db->getNativeConnection()->pgsqlGetNotify(\PDO::FETCH_ASSOC, 60000);
        } while (true);
        return Command::SUCCESS;
    }
}
