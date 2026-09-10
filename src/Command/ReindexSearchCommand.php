<?php

declare(strict_types=1);

namespace App\Command;

use App\Database\Connections;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:search:reindex', description: 'Rebuild PostgreSQL search and schedule external indexing when configured')]
final class ReindexSearchCommand extends Command
{
    public function __construct(private Connections $connections, #[Autowire(env: 'SEARCH_PROVIDER')] private string $provider) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $db = $this->connections->get('worker');
        $db->executeQuery('SELECT braindump.configure_search(?)', [$this->provider === 'opensearch' ? 'true' : 'false']);
        $count = $db->fetchOne('SELECT braindump.reindex_search()');
        $output->writeln(sprintf('Reindexed %d recordings; external indexing, if enabled, is handled by app:reconcile-work.', $count));
        return Command::SUCCESS;
    }
}
